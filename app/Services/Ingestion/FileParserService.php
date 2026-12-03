<?php

namespace App\Services\Ingestion;

use App\Services\Ai\GeminiClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

class FileParserService
{
    public function __construct(
        protected GeminiClient $gemini
    ) {}

    /**
     * Store and parse a PDF brochure / menu / document.
     *
     * @return array<string, mixed>
     */
    public function parsePdf(UploadedFile $file, int $websiteId, ?string $geminiKey = null): array
    {
        $path = $file->store("websites/{$websiteId}/documents", 'public');
        $fullPath = Storage::disk('public')->path($path);
        $text = '';
        $method = 'none';

        if (class_exists(PdfParser::class)) {
            try {
                $parser = new PdfParser();
                $pdf = $parser->parseFile($fullPath);
                $text = trim((string) $pdf->getText());
                if ($text !== '') {
                    $method = 'smalot_pdfparser';
                }
            } catch (Throwable) {
                // Fall back to pdftotext
            }
        }

        if ($text === '' && function_exists('exec')) {
            $escaped = escapeshellarg($fullPath);
            $output = [];
            $code = 0;
            @exec("pdftotext -layout {$escaped} - 2>/dev/null", $output, $code);
            if ($code === 0 && ! empty($output)) {
                $text = trim(implode("\n", $output));
                if ($text !== '') {
                    $method = 'pdftotext';
                }
            }
        }

        $isScanned = $text === '';
        $items = $text !== '' ? $this->extractPriceItemsFromText($text) : [];

        return [
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/pdf',
            'status' => $isScanned ? 'blocked' : 'processed',
            'blocked_reason' => $isScanned
                ? 'This PDF appears to be scanned/image-only with no selectable text.'
                : null,
            'raw_text' => $text,
            'structured_data' => [
                'items' => $items,
                'extraction_method' => $method,
                'is_scanned' => $isScanned,
            ],
            'metadata' => [
                'size_bytes' => $file->getSize(),
                'item_count' => count($items),
            ],
        ];
    }

    /**
     * Store and parse a price list (CSV, TSV, XLSX, XLS, JSON, TXT, MD, or PDF).
     *
     * @return array<string, mixed>
     */
    public function parsePriceList(UploadedFile $file, int $websiteId, ?string $geminiKey = null): array
    {
        $ext = Str::lower($file->getClientOriginalExtension());
        if ($ext === 'pdf') {
            return $this->parsePdf($file, $websiteId, $geminiKey);
        }

        $path = $file->store("websites/{$websiteId}/pricelists", 'public');
        $fullPath = Storage::disk('public')->path($path);
        $items = [];
        $rawText = '';

        if (in_array($ext, ['csv', 'tsv'], true)) {
            $rawText = (string) @file_get_contents($fullPath);
            $items = $this->parseDelimitedFile($fullPath, $ext === 'tsv' ? "\t" : $this->detectDelimiter($rawText));
        } elseif (in_array($ext, ['xlsx', 'xls'], true) && class_exists(IOFactory::class)) {
            try {
                $spreadsheet = IOFactory::load($fullPath);
                $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
                $items = $this->rowsToPriceItems($rows);
                $rawText = collect($rows)
                    ->map(fn ($r) => implode(' | ', array_filter(array_map('strval', $r), fn ($v) => trim($v) !== '')))
                    ->filter()
                    ->implode("\n");
            } catch (Throwable $e) {
                return [
                    'file_path' => $path,
                    'original_filename' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'status' => 'error',
                    'blocked_reason' => 'Could not read spreadsheet: ' . $e->getMessage(),
                    'raw_text' => '',
                    'structured_data' => ['items' => []],
                    'metadata' => ['size_bytes' => $file->getSize()],
                ];
            }
        } elseif ($ext === 'json') {
            $rawText = (string) @file_get_contents($fullPath);
            $decoded = json_decode($rawText, true);
            if (is_array($decoded)) {
                $items = $this->normalizeJsonPriceItems($decoded);
            }
        } else {
            $rawText = (string) @file_get_contents($fullPath);
            $items = $this->extractPriceItemsFromText($rawText);
        }

        return [
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'status' => 'processed',
            'blocked_reason' => null,
            'raw_text' => $rawText,
            'structured_data' => [
                'items' => $items,
            ],
            'metadata' => [
                'size_bytes' => $file->getSize(),
                'extension' => $ext,
                'item_count' => count($items),
            ],
        ];
    }

    /**
     * Store a business photo and optionally describe visible content via Gemini Vision.
     *
     * @return array<string, mixed>
     */
    public function processPhoto(UploadedFile $file, int $websiteId, ?string $caption = null, ?string $geminiKey = null): array
    {
        $path = $file->store("websites/{$websiteId}/photos", 'public');
        $fullPath = Storage::disk('public')->path($path);
        $imageInfo = @getimagesize($fullPath);
        $width = $imageInfo[0] ?? null;
        $height = $imageInfo[1] ?? null;
        $mime = $imageInfo['mime'] ?? $file->getMimeType() ?? 'image/jpeg';

        $aiDescription = null;
        $suggestedRole = 'gallery';

        if ($this->gemini->isConfigured($geminiKey) && ($file->getSize() ?? 0) <= 6 * 1024 * 1024) {
            try {
                $bytes = @file_get_contents($fullPath);
                if ($bytes !== false) {
                    $result = $this->gemini->generateJson(
                        'You inspect a single business photo. Describe ONLY what is directly visible. Do NOT invent business names, prices, locations, or claims not visible in the image.',
                        'Return JSON: {"alt_text": "concise factual description of what is visible", "suggested_role": "hero|gallery|product|team|interior|exterior"}',
                        [['mime_type' => $mime, 'data' => base64_encode($bytes)]],
                        $geminiKey,
                        null,
                        0.1
                    );
                    $aiDescription = $result['alt_text'] ?? null;
                    $suggestedRole = $result['suggested_role'] ?? 'gallery';
                }
            } catch (Throwable) {
                // Keep photo usable even if vision fails
            }
        }

        $displayCaption = filled($caption) ? trim($caption) : ($aiDescription ?: '');

        return [
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $mime,
            'status' => 'processed',
            'raw_text' => $displayCaption,
            'structured_data' => [
                'url' => Storage::disk('public')->url($path),
                'caption' => $displayCaption,
                'suggested_role' => $suggestedRole,
            ],
            'metadata' => [
                'width' => $width,
                'height' => $height,
                'size_bytes' => $file->getSize(),
                'user_caption' => $caption,
                'ai_alt_text' => $aiDescription,
            ],
        ];
    }

    protected function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\r\n") ?: '';
        $counts = [
            ',' => substr_count($firstLine, ','),
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
            '|' => substr_count($firstLine, '|'),
        ];
        arsort($counts);

        return array_key_first($counts) ?: ',';
    }

    /**
     * @return array<int, array<string, string>>
     */
    protected function parseDelimitedFile(string $fullPath, string $delimiter): array
    {
        $rows = [];
        if (($handle = @fopen($fullPath, 'r')) !== false) {
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rows[] = $row;
            }
            fclose($handle);
        }

        return $this->rowsToPriceItems($rows);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @return array<int, array<string, string>>
     */
    protected function rowsToPriceItems(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => count(array_filter($r, fn ($c) => trim((string) $c) !== '')) > 0));
        if (empty($rows)) {
            return [];
        }

        $firstRowLower = array_map(fn ($v) => Str::lower(trim((string) $v)), $rows[0]);
        $hasHeader = collect($firstRowLower)->contains(fn ($h) => in_array($h, ['item', 'name', 'service', 'product', 'title', 'price', 'cost', 'rate', 'description', 'category'], true));

        $headers = $hasHeader ? $firstRowLower : [];
        $dataRows = $hasHeader ? array_slice($rows, 1) : $rows;

        $items = [];
        foreach ($dataRows as $row) {
            $cells = array_map(fn ($v) => trim((string) $v), $row);
            if ($hasHeader) {
                $assoc = [];
                foreach ($headers as $idx => $h) {
                    $assoc[$h] = $cells[$idx] ?? '';
                }
                $name = $assoc['name'] ?? $assoc['item'] ?? $assoc['service'] ?? $assoc['product'] ?? $assoc['title'] ?? ($cells[0] ?? '');
                $price = $assoc['price'] ?? $assoc['cost'] ?? $assoc['rate'] ?? ($cells[1] ?? '');
                $desc = $assoc['description'] ?? $assoc['details'] ?? $assoc['notes'] ?? ($cells[2] ?? '');
                $category = $assoc['category'] ?? $assoc['group'] ?? '';
            } else {
                $name = $cells[0] ?? '';
                $price = $cells[1] ?? '';
                $desc = $cells[2] ?? '';
                $category = $cells[3] ?? '';
            }

            if ($name === '') {
                continue;
            }

            $items[] = [
                'name' => $name,
                'price' => $price,
                'description' => $desc,
                'category' => $category,
            ];
        }

        return $items;
    }

    /**
     * @param  array<mixed>  $decoded
     * @return array<int, array<string, string>>
     */
    protected function normalizeJsonPriceItems(array $decoded): array
    {
        $list = array_is_list($decoded) ? $decoded : ($decoded['items'] ?? $decoded['services'] ?? $decoded['menu'] ?? []);
        if (! is_array($list)) {
            return [];
        }

        $items = [];
        foreach ($list as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $name = trim((string) ($entry['name'] ?? $entry['title'] ?? $entry['service'] ?? $entry['item'] ?? ''));
            if ($name === '') {
                continue;
            }
            $items[] = [
                'name' => $name,
                'price' => trim((string) ($entry['price'] ?? $entry['rate'] ?? $entry['cost'] ?? '')),
                'description' => trim((string) ($entry['description'] ?? $entry['details'] ?? '')),
                'category' => trim((string) ($entry['category'] ?? '')),
            ];
        }

        return $items;
    }

    /**
     * Parse price lines from free-form text (e.g., PDF menus or TXT price lists).
     *
     * @return array<int, array<string, string>>
     */
    public function extractPriceItemsFromText(string $text): array
    {
        $lines = preg_split('/\R+/', $text) ?: [];
        $items = [];

        foreach ($lines as $line) {
            $clean = trim(preg_replace('/\s{2,}/', ' | ', trim($line)) ?? '');
            if ($clean === '' || mb_strlen($clean) > 220) {
                continue;
            }

            // Match "Item Name ... $12.50" or "Item Name | €15" or "Item Name - ₹450"
            if (preg_match('/^(.+?)\s*(?:\.{2,}|\||-|—|:|\s)\s*((?:[$€£₹]|USD|EUR|GBP|INR)\s*\d+(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?\s*(?:USD|EUR|GBP|INR))(?:\s*(?:\||-|—)\s*(.+))?$/iu', $clean, $m)) {
                $name = trim($m[1], " .|-:\t");
                $price = trim($m[2]);
                $desc = isset($m[3]) ? trim($m[3]) : '';
                if ($name !== '' && mb_strlen($name) >= 2 && ! preg_match('/^(total|subtotal|tax|page\s+\d+)/i', $name)) {
                    $items[] = [
                        'name' => $name,
                        'price' => $price,
                        'description' => $desc,
                        'category' => '',
                    ];
                }
            }
        }

        return array_values(array_slice($items, 0, 120));
    }
}
