<?php

namespace Tests\Feature;

use App\Models\Clarification;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_loads(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('AI Builds My Website');
        $response->assertSee('Never invent facts');
    }

    public function test_intake_handles_price_list_photos_and_conflicting_phone_numbers(): void
    {
        Storage::fake('public');

        Http::fake([
            'existing-bakery.test*' => Http::response(
                '<html><head><title>Bella Bakery</title><script type="application/ld+json">'
                . json_encode([
                    '@type' => 'Bakery',
                    'name' => 'Bella Bakery',
                    'telephone' => '(512) 555-0142',
                    'address' => ['streetAddress' => '100 Main St', 'addressLocality' => 'Austin'],
                ])
                . '</script></head><body>Fresh sourdough daily.</body></html>',
                200
            ),
            'html.duckduckgo.com/*' => Http::response('<html><body></body></html>', 200),
            'nominatim.openstreetmap.org/*' => Http::response([], 200),
        ]);

        $csvContent = "Item,Price,Description\nSourdough Loaf,$8.50,Naturally leavened\nCroissant,$4.25,French butter";
        $priceList = UploadedFile::fake()->createWithContent('menu.csv', $csvContent);
        $photo = UploadedFile::fake()->image('bakery.jpg', 800, 600);

        $response = $this->post('/websites', [
            'business_name' => 'Bella Bakery',
            'city' => 'Austin',
            'website_url' => 'https://existing-bakery.test',
            'user_notes' => 'Call us at (512) 555-0199 for catering orders.',
            'price_lists' => [$priceList],
            'photos' => [$photo],
        ]);

        $website = Website::firstOrFail();
        $response->assertRedirect(route('websites.show', $website));

        // Disagreement between (512) 555-0142 and (512) 555-0199 must create a conflict clarification
        $conflict = Clarification::where('website_id', $website->id)
            ->where('type', 'conflict')
            ->where('fact_key', 'phone')
            ->first();

        $this->assertNotNull($conflict);
        $this->assertEquals('pending', $conflict->status);
        $this->assertCount(2, $conflict->options_json);

        // Resolve conflict in favor of (512) 555-0142
        $this->post("/websites/{$website->id}/clarifications/{$conflict->id}/resolve", [
            'action' => 'resolve',
            'value' => '(512) 555-0142',
        ])->assertRedirect();

        $this->assertEquals('resolved', $conflict->fresh()->status);
        $this->assertDatabaseHas('extracted_facts', [
            'website_id' => $website->id,
            'fact_key' => 'phone',
            'fact_value' => '(512) 555-0142',
            'status' => 'user_provided',
        ]);
        $this->assertDatabaseHas('extracted_facts', [
            'website_id' => $website->id,
            'fact_key' => 'phone',
            'fact_value' => '(512) 555-0199',
            'status' => 'rejected',
        ]);
    }

    public function test_handles_multiple_businesses_with_same_name_disambiguation(): void
    {
        Http::fake([
            'html.duckduckgo.com/*' => Http::response('<html><body></body></html>', 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                [
                    'place_id' => 101,
                    'name' => 'Oakwood Dental',
                    'display_name' => 'Oakwood Dental, 120 Oak Ave, Austin, TX',
                    'address' => ['house_number' => '120', 'road' => 'Oak Ave', 'city' => 'Austin', 'state' => 'TX'],
                    'extratags' => ['phone' => '512-555-1111'],
                ],
                [
                    'place_id' => 202,
                    'name' => 'Oakwood Dental',
                    'display_name' => 'Oakwood Dental, 940 Congress Ave, Austin, TX',
                    'address' => ['house_number' => '940', 'road' => 'Congress Ave', 'city' => 'Austin', 'state' => 'TX'],
                    'extratags' => ['phone' => '512-555-2222'],
                ],
            ], 200),
        ]);

        $this->post('/websites', [
            'business_name' => 'Oakwood Dental',
            'city' => 'Austin',
        ])->assertRedirect();

        $website = Website::firstOrFail();
        $this->assertEquals('needs_clarification', $website->status);

        $disambig = Clarification::where('website_id', $website->id)
            ->where('type', 'disambiguation')
            ->first();

        $this->assertNotNull($disambig);
        $this->assertCount(2, $disambig->options_json);

        // User confirms option 0
        $this->post("/websites/{$website->id}/clarifications/{$disambig->id}/resolve", [
            'action' => 'resolve',
            'selected_option' => 0,
        ])->assertRedirect();

        $this->assertEquals('resolved', $disambig->fresh()->status);
        $this->assertDatabaseHas('extracted_facts', [
            'website_id' => $website->id,
            'fact_key' => 'phone',
            'fact_value' => '512-555-1111',
            'status' => 'user_provided',
        ]);
    }

    public function test_handles_social_sites_that_block_scraping(): void
    {
        Http::fake([
            'www.instagram.com/*' => Http::response('<html><body>Log in to Instagram</body></html>', 403),
            'html.duckduckgo.com/*' => Http::response('<html><body></body></html>', 200),
            'nominatim.openstreetmap.org/*' => Http::response([], 200),
        ]);

        $this->post('/websites', [
            'business_name' => 'Verde Coffee',
            'city' => 'Austin',
            'social_links' => ['https://www.instagram.com/verdecoffeeatx/'],
        ])->assertRedirect();

        $website = Website::firstOrFail();

        $this->assertDatabaseHas('website_sources', [
            'website_id' => $website->id,
            'type' => 'social_link',
            'status' => 'blocked',
        ]);

        $blockedClarification = Clarification::where('website_id', $website->id)
            ->where('type', 'blocked_source')
            ->first();

        $this->assertNotNull($blockedClarification);

        // Owner pastes bio from Instagram
        $this->post("/websites/{$website->id}/clarifications/{$blockedClarification->id}/resolve", [
            'action' => 'resolve',
            'value' => 'Specialty pour-over coffee. Open Mon-Sat 7am-4pm. Email hello@verdecoffee.test',
        ])->assertRedirect();

        $this->assertDatabaseHas('website_sources', [
            'website_id' => $website->id,
            'type' => 'social_link',
            'status' => 'processed',
        ]);
        $this->assertDatabaseHas('extracted_facts', [
            'website_id' => $website->id,
            'fact_key' => 'email',
            'fact_value' => 'hello@verdecoffee.test',
        ]);
    }

    public function test_generate_audits_hallucinations_edit_regenerate_section_and_publish(): void
    {
        config(['services.gemini.key' => 'test-fake-key-for-http-mock']);

        $website = Website::create([
            'slug' => 'oak-cafe-austin',
            'business_name' => 'Oak Cafe',
            'city' => 'Austin',
            'status' => 'ready',
        ]);

        $website->facts()->create([
            'fact_key' => 'phone',
            'fact_label' => 'Phone Number',
            'fact_value' => '(512) 555-7700',
            'normalized_value' => '5125557700',
            'status' => 'verified',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'ai_summary' => 'Oak Cafe in Austin.',
                                    'theme' => [
                                        'primary' => '#1e293b',
                                        'secondary' => '#334155',
                                        'accent' => '#d97706',
                                        'background' => '#fafaf9',
                                        'surface' => '#ffffff',
                                        'text' => '#0f172a',
                                        'font_style' => 'modern',
                                    ],
                                    'seo' => ['title' => 'Oak Cafe Austin', 'meta_description' => 'Oak Cafe in Austin'],
                                    'sections' => [
                                        [
                                            'section_key' => 'hero',
                                            'type' => 'hero',
                                            'title' => 'Welcome to Oak Cafe',
                                            'subtitle' => 'Austin neighborhood cafe.',
                                            'source_refs' => [1],
                                            'content' => ['cta_text' => 'Contact Us', 'cta_target' => '#contact', 'hero_image_url' => '', 'highlights' => ['Austin, TX']],
                                        ],
                                        [
                                            'section_key' => 'contact',
                                            'type' => 'contact',
                                            'title' => 'Get in Touch',
                                            'subtitle' => '',
                                            'source_refs' => [1],
                                            // Deliberately inject an unverified phone number to test FactAuditorService!
                                            'content' => ['phone' => '999-999-9999', 'email' => 'fake@invented.com', 'address' => 'Austin'],
                                        ],
                                    ],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'title' => 'Freshly Brewed at Oak Cafe',
                                    'subtitle' => 'Warm neighborhood hospitality in Austin.',
                                    'source_refs' => [1],
                                    'content' => ['cta_text' => 'Call Now', 'cta_target' => '#contact', 'hero_image_url' => '', 'highlights' => ['Austin']],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200),
        ]);

        // 1. Unpublished public URL must 404
        $this->get('/site/oak-cafe-austin')->assertStatus(404);

        // 2. Generate site
        $this->post("/websites/{$website->id}/generate")->assertRedirect();

        $contactSection = WebsiteSection::where('website_id', $website->id)->where('type', 'contact')->firstOrFail();
        // FactAuditor must have stripped the hallucinated email and replaced fake phone with verified phone!
        $this->assertEquals('', $contactSection->content_json['email']);
        $this->assertEquals('(512) 555-7700', $contactSection->content_json['phone']);

        // 3. Edit hero section inline
        $hero = WebsiteSection::where('website_id', $website->id)->where('type', 'hero')->firstOrFail();
        $this->patch("/websites/{$website->id}/sections/{$hero->id}", [
            'title' => 'Edited Oak Cafe Title',
            'subtitle' => 'Austin coffee & pastries',
            'is_visible' => '1',
        ])->assertRedirect();

        $this->assertEquals('Edited Oak Cafe Title', $hero->fresh()->title);

        // 4. Regenerate hero section with AI instruction
        $this->post("/websites/{$website->id}/sections/{$hero->id}/regenerate", [
            'instruction' => 'Make it warmer',
        ])->assertRedirect();

        $this->assertEquals('Freshly Brewed at Oak Cafe', $hero->fresh()->title);

        // 5. Publish and visit public URL
        $this->post("/websites/{$website->id}/publish")->assertRedirect();
        $this->assertEquals('published', $website->fresh()->status);

        $publicResp = $this->get('/site/oak-cafe-austin');
        $publicResp->assertStatus(200);
        $publicResp->assertSee('Freshly Brewed at Oak Cafe');
        $publicResp->assertDontSee('Draft Preview Mode');
    }

    public function test_studio_admin_protection_allows_public_home_showcase_and_blocks_ai_generation_until_login(): void
    {
        Storage::fake('public');

        config([
            'services.studio.username' => 'owner',
            'services.studio.password' => 'super-secret-pass',
        ]);

        $published = Website::create([
            'slug' => 'public-bakery',
            'business_name' => 'Public Bakery',
            'city' => 'Austin',
            'status' => 'published',
            'published_at' => now(),
            'published_snapshot_json' => [
                'business_name' => 'Public Bakery',
                'city' => 'Austin',
                'theme' => ['primary' => '#1e293b', 'secondary' => '#334155', 'accent' => '#d97706', 'background' => '#fafaf9', 'surface' => '#ffffff', 'text' => '#0f172a', 'font_style' => 'modern'],
                'seo' => ['title' => 'Public Bakery', 'meta_description' => ''],
                'sections' => [[
                    'section_key' => 'hero',
                    'type' => 'hero',
                    'title' => 'Public Bakery Live',
                    'subtitle' => 'Open to everyone',
                    'content' => [],
                ]],
            ],
        ]);

        $draft = Website::create([
            'slug' => 'secret-draft',
            'business_name' => 'Secret Draft',
            'city' => 'Austin',
            'status' => 'draft',
        ]);

        Storage::disk('public')->put("websites/{$published->id}/photos/test.jpg", 'fake-bytes');

        // 1. Main page is publicly viewable showing published websites, while hiding unpublished drafts
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Public Bakery')
            ->assertDontSee('Secret Draft')
            ->assertSee('Admin Login');

        // 2. Trying to open workspace, generate with AI, or delete redirects to /admin/login
        $this->get("/websites/{$published->id}")->assertRedirect(route('studio.login'));
        $this->post('/websites', ['business_name' => 'Test'])->assertRedirect(route('studio.login'));
        $this->post("/websites/{$published->id}/generate")->assertRedirect(route('studio.login'));
        $this->delete("/websites/{$published->id}")->assertRedirect(route('studio.login'));

        // 3. Published site remains public without admin login
        $this->get('/site/public-bakery')
            ->assertStatus(200)
            ->assertSee('Public Bakery Live');

        // 4. Wrong password is rejected
        $this->post('/admin/login', [
            'username' => 'owner',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('password');
        $this->get("/websites/{$published->id}")->assertRedirect(route('studio.login'));

        // 5. Correct credentials unlock full Studio (including drafts, Delete, and Log Out)
        $this->post('/admin/login', [
            'username' => 'owner',
            'password' => 'super-secret-pass',
        ])->assertRedirect("/websites/{$published->id}");
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Secret Draft')
            ->assertSee('Delete')
            ->assertSee('Log Out');

        // 6. Admin can delete a published website and its uploaded files directory
        $this->delete("/websites/{$published->id}")->assertRedirect('/');
        $this->assertDatabaseMissing('websites', ['id' => $published->id]);
        $this->assertFalse(Storage::disk('public')->exists("websites/{$published->id}/photos/test.jpg"));

        // 7. Logout locks Studio again
        $this->post('/admin/logout')->assertRedirect(route('studio.login'));
        $this->get("/websites/{$draft->id}")->assertRedirect(route('studio.login'));
    }
}
