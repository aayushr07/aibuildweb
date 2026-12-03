<?php

namespace App\Services\WebsiteBuilder;

use App\Models\Website;
use Illuminate\Support\Str;

class FactAuditorService
{
    /**
     * Audit AI-generated site data against verified facts & sources so no hallucinated
     * phone numbers or emails slip into the published site.
     *
     * @param  array<string, mixed>  $generated
     * @return array{data: array<string, mixed>, warnings: array<int, string>}
     */
    public function auditSitePayload(Website $website, array $generated): array
    {
        $warnings = [];
        $allowedPhones = $this->allowedPhoneMap($website);
        $allowedEmails = $this->allowedEmailMap($website);

        $sections = $generated['sections'] ?? [];
        if (is_array($sections)) {
            foreach ($sections as $idx => $section) {
                if (! is_array($section)) {
                    continue;
                }
                $result = $this->auditSectionPayload($website, $section, $allowedPhones, $allowedEmails);
                $sections[$idx] = $result['section'];
                $warnings = array_merge($warnings, $result['warnings']);
            }
            $generated['sections'] = $sections;
        }

        return [
            'data' => $generated,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, string>|null  $allowedPhones
     * @param  array<string, string>|null  $allowedEmails
     * @return array{section: array<string, mixed>, warnings: array<int, string>}
     */
    public function auditSectionPayload(
        Website $website,
        array $section,
        ?array $allowedPhones = null,
        ?array $allowedEmails = null
    ): array {
        $allowedPhones ??= $this->allowedPhoneMap($website);
        $allowedEmails ??= $this->allowedEmailMap($website);
        $warnings = [];

        $content = $section['content'] ?? [];
        if (is_array($content)) {
            if (! empty($content['phone']) && is_string($content['phone'])) {
                $norm = $this->normalizePhone($content['phone']);
                if ($norm !== '' && ! isset($allowedPhones[$norm])) {
                    $warnings[] = "Removed unverified phone number '{$content['phone']}' from {$section['type']} section.";
                    $content['phone'] = array_values($allowedPhones)[0] ?? '';
                }
            }

            if (! empty($content['email']) && is_string($content['email'])) {
                $normEmail = Str::lower(trim($content['email']));
                if ($normEmail !== '' && ! isset($allowedEmails[$normEmail])) {
                    $warnings[] = "Removed unverified email '{$content['email']}' from {$section['type']} section.";
                    $content['email'] = array_values($allowedEmails)[0] ?? '';
                }
            }

            $section['content'] = $content;
        }

        return [
            'section' => $section,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function allowedPhoneMap(Website $website): array
    {
        $map = [];
        $values = $website->facts()
            ->where('fact_key', 'phone')
            ->whereNotIn('status', ['rejected'])
            ->pluck('fact_value');

        foreach ($values as $p) {
            $raw = trim((string) $p);
            $norm = $this->normalizePhone($raw);
            if ($norm !== '' && ! isset($map[$norm])) {
                $map[$norm] = $raw;
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    protected function allowedEmailMap(Website $website): array
    {
        $map = [];
        $values = $website->facts()
            ->where('fact_key', 'email')
            ->whereNotIn('status', ['rejected'])
            ->pluck('fact_value');

        foreach ($values as $e) {
            $raw = trim((string) $e);
            $norm = Str::lower($raw);
            if ($norm !== '' && ! isset($map[$norm])) {
                $map[$norm] = $raw;
            }
        }

        return $map;
    }

    protected function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) > 10) {
            return substr($digits, -10);
        }

        return $digits;
    }
}
