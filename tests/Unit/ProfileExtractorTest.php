<?php

namespace Tests\Unit;

use App\Services\ProfileExtractor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfileExtractorTest extends TestCase
{
    public function test_it_extracts_profile_with_structured_openai_response(): void
    {
        config([
            'services.openai.api_key' => 'test-key',
            'services.openai.model' => 'gpt-test',
        ]);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'output_text' => json_encode([
                    'techSkills' => ['PHP', 'Laravel', 'Vue 3'],
                    'yearsOfExperience' => 6,
                    'seniority' => 'senior',
                    'locationPreference' => 'remote nebo hybrid',
                ], JSON_THROW_ON_ERROR),
            ]),
        ]);

        $profile = app(ProfileExtractor::class)->extract(
            'Pavel má 6 let zkušeností s PHP, Laravel a Vue 3. Preferuje remote nebo hybrid.'
        );

        $this->assertSame(['PHP', 'Laravel', 'Vue 3'], $profile['techSkills']);
        $this->assertSame(6, $profile['yearsOfExperience']);
        $this->assertSame('senior', $profile['seniority']);
        $this->assertSame('remote nebo hybrid', $profile['locationPreference']);

        Http::assertSent(function (Request $request): bool {
            $payload = $request->data();

            return $request->url() === 'https://api.openai.com/v1/responses'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && ($payload['model'] ?? null) === 'gpt-test'
                && ($payload['text']['format']['type'] ?? null) === 'json_schema'
                && ($payload['text']['format']['schema']['properties']['seniority']['anyOf'][0]['enum'] ?? null) === ['junior', 'medior', 'senior'];
        });
    }

    public function test_it_normalizes_untrusted_profile_values(): void
    {
        $profile = ProfileExtractor::normalize([
            'techSkills' => [' PHP ', 'Laravel', 'PHP', 123, ''],
            'yearsOfExperience' => '4',
            'seniority' => 'lead',
            'locationPreference' => ' Praha ',
        ]);

        $this->assertSame(['PHP', 'Laravel'], $profile['techSkills']);
        $this->assertSame(4, $profile['yearsOfExperience']);
        $this->assertNull($profile['seniority']);
        $this->assertSame('Praha', $profile['locationPreference']);
    }
}
