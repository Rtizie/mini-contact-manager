<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ProfileExtractor
{
    /**
     * @return array{techSkills: list<string>, yearsOfExperience: int|float|null, seniority: 'junior'|'medior'|'senior'|null, locationPreference: string|null}
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function extract(string $description): array
    {
        $description = trim($description);

        if ($description === '') {
            throw new RuntimeException('Contact description is empty.');
        }

        $apiKey = config('services.openai.api_key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('OpenAI API key is not configured.');
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->post('https://api.openai.com/v1/responses', [
                'model' => config('services.openai.model', 'gpt-4o-mini'),
                'input' => [
                    [
                        'role' => 'system',
                        'content' => 'Extract a concise candidate/contact profile from the user text. Return only values supported by the text. Use null when a value is not present; do not guess.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $description,
                    ],
                ],
                'text' => [
                    'format' => [
                        'type' => 'json_schema',
                        'name' => 'contact_profile',
                        'strict' => true,
                        'schema' => self::schema(),
                    ],
                ],
                'max_output_tokens' => 500,
            ])
            ->throw();

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('OpenAI returned an invalid response.');
        }

        return self::normalize(self::decodeOutput($payload));
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'techSkills',
                'yearsOfExperience',
                'seniority',
                'locationPreference',
            ],
            'properties' => [
                'techSkills' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'yearsOfExperience' => [
                    'anyOf' => [
                        ['type' => 'number'],
                        ['type' => 'null'],
                    ],
                ],
                'seniority' => [
                    'anyOf' => [
                        [
                            'type' => 'string',
                            'enum' => ['junior', 'medior', 'senior'],
                        ],
                        ['type' => 'null'],
                    ],
                ],
                'locationPreference' => [
                    'anyOf' => [
                        ['type' => 'string'],
                        ['type' => 'null'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    public static function decodeOutput(?array $payload): array
    {
        if ($payload === null) {
            throw new RuntimeException('OpenAI returned an empty response.');
        }

        $json = self::findOutputText($payload);

        if ($json === null) {
            throw new RuntimeException('OpenAI response did not contain JSON output.');
        }

        try {
            $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new RuntimeException('OpenAI response was not valid JSON.', previous: $exception);
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('OpenAI response JSON was not an object.');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array{techSkills: list<string>, yearsOfExperience: int|float|null, seniority: 'junior'|'medior'|'senior'|null, locationPreference: string|null}
     */
    public static function normalize(array $profile): array
    {
        $skills = $profile['techSkills'] ?? [];
        $skills = is_array($skills) ? $skills : [];

        $techSkills = [];
        foreach ($skills as $skill) {
            if (! is_string($skill)) {
                continue;
            }

            $skill = trim($skill);
            if ($skill !== '' && ! in_array($skill, $techSkills, true)) {
                $techSkills[] = $skill;
            }
        }

        $years = $profile['yearsOfExperience'] ?? null;
        if (! is_int($years) && ! is_float($years)) {
            $years = is_numeric($years) ? $years + 0 : null;
        }

        $seniority = $profile['seniority'] ?? null;
        if (! in_array($seniority, ['junior', 'medior', 'senior', null], true)) {
            $seniority = null;
        }

        $locationPreference = $profile['locationPreference'] ?? null;
        if (is_string($locationPreference)) {
            $locationPreference = trim($locationPreference) ?: null;
        } else {
            $locationPreference = null;
        }

        return [
            'techSkills' => $techSkills,
            'yearsOfExperience' => $years,
            'seniority' => $seniority,
            'locationPreference' => $locationPreference,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function findOutputText(array $payload): ?string
    {
        if (isset($payload['output_text']) && is_string($payload['output_text'])) {
            return $payload['output_text'];
        }

        $output = $payload['output'] ?? [];
        if (! is_array($output)) {
            return null;
        }

        foreach ($output as $item) {
            if (! is_array($item)) {
                continue;
            }

            $content = $item['content'] ?? [];
            if (! is_array($content)) {
                continue;
            }

            foreach ($content as $contentPart) {
                if (! is_array($contentPart)) {
                    continue;
                }

                if (isset($contentPart['text']) && is_string($contentPart['text'])) {
                    return $contentPart['text'];
                }
            }
        }

        return null;
    }
}
