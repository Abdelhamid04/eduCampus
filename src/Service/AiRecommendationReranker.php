<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AiRecommendationReranker
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @param array<int, array{produit: object, score: float, reason: string}> $candidates
     * @return array{items: array<int, array{produit: object, score: float, reason: string}>, used_ai: bool, debug_reason: string}
     */
    public function rerank(array $candidates, ?User $user, int $limit = 6): array
    {
        if (!$this->isEnabled() || $candidates === []) {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => $candidates === [] ? 'Aucun candidat a classer.' : 'AI_RECO_ENABLED desactive.',
            ];
        }

        // $provider = strtolower($this->readEnv('AI_PROVIDER', 'gemini'));
        // if ($provider === 'openai') {
        return $this->rerankWithOpenAi($candidates, $user, $limit);
        // }
        // if ($provider !== 'gemini') {
        //     return [
        //         'items' => array_slice($candidates, 0, $limit),
        //         'used_ai' => false,
        //         'debug_reason' => 'Provider AI non supporte. Utiliser AI_PROVIDER=gemini ou openai.',
        //     ];
        // }

        // return $this->rerankWithGemini($candidates, $user, $limit);
    }

    /**
     * @param array<int, array{produit: object, score: float, reason: string}> $candidates
     * @return array{items: array<int, array{produit: object, score: float, reason: string}>, used_ai: bool, debug_reason: string}
     */
    private function rerankWithGemini(array $candidates, ?User $user, int $limit): array
    {
        $apiKey = $this->readEnv('GEMINI_API_KEY', '');
        if ($apiKey === '') {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'GEMINI_API_KEY manquante.',
            ];
        }

        $payloadCandidates = [];
        foreach ($candidates as $item) {
            $produit = $item['produit'];
            if (!method_exists($produit, 'getId')) {
                continue;
            }

            $payloadCandidates[] = [
                'id' => (int) ($produit->getId() ?? 0),
                'nom' => method_exists($produit, 'getNom') ? (string) ($produit->getNom() ?? '') : '',
                'categorie' => method_exists($produit, 'getCategorie') ? (string) ($produit->getCategorie() ?? '') : '',
                'type' => method_exists($produit, 'getType') ? (string) ($produit->getType() ?? '') : '',
                'prix' => method_exists($produit, 'getPrix') ? (float) ($produit->getPrix() ?? 0) : 0.0,
                'score_v1' => (float) ($item['score'] ?? 0),
                'reason_v1' => (string) ($item['reason'] ?? ''),
            ];
        }

        if ($payloadCandidates === []) {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'Candidats invalides pour le reranking AI.',
            ];
        }

        $email = $user?->getUserIdentifier() ?? 'guest';
        $model = $this->readEnv('GEMINI_MODEL', 'gemini-2.0-flash');
        $apiVersion = $this->readEnv('GEMINI_API_VERSION', 'v1');

        $system = 'You rank ecommerce products for one user. Return strict JSON only.';
        $userPrompt = json_encode([
            'task' => 'Rerank candidates for better purchase likelihood while preserving diversity.',
            'max_results' => $limit,
            'user' => [
                'identifier' => $email,
            ],
            'candidates' => $payloadCandidates,
            'output_schema' => [
                'ranked_ids' => [1, 2, 3],
                'reasons' => [
                    '1' => 'short reason in french',
                ],
            ],
            'rules' => [
                'Use only candidate ids.',
                'Prefer in-stock high intent items.',
                'Return at most max_results ids.',
                'Reason per id max 12 words.',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($userPrompt) || $userPrompt === '') {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'Prompt AI vide.',
            ];
        }

        try {
            $payload = [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [
                            ['text' => $system . "\n\n" . $userPrompt],
                        ],
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                ],
            ];

            $callGemini = function (string $version) use ($model, $apiKey, $payload): array {
                $endpoint = sprintf(
                    'https://generativelanguage.googleapis.com/%s/models/%s:generateContent',
                    rawurlencode($version),
                    rawurlencode($model)
                );

                $response = $this->httpClient->request('POST', $endpoint, [
                    'query' => ['key' => $apiKey],
                    'headers' => ['Content-Type' => 'application/json'],
                    'json' => $payload,
                    'timeout' => 8.0,
                ]);

                return [
                    'status' => $response->getStatusCode(),
                    'data' => $response->toArray(false),
                ];
            };

            $result = $callGemini($apiVersion);
            $statusCode = (int) ($result['status'] ?? 500);
            $data = is_array($result['data'] ?? null) ? $result['data'] : [];

            if ($statusCode === 404 && strtolower($apiVersion) === 'v1') {
                $result = $callGemini('v1beta');
                $statusCode = (int) ($result['status'] ?? 500);
                $data = is_array($result['data'] ?? null) ? $result['data'] : [];
            }
            if ($statusCode >= 400) {
                $errorType = (string) ($data['error']['status'] ?? 'http_error');
                $errorMsg = (string) ($data['error']['message'] ?? ('HTTP ' . $statusCode));

                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'Gemini error: ' . $errorType . ' - ' . $errorMsg,
                ];
            }

            $content = (string) (($data['candidates'][0]['content']['parts'][0]['text'] ?? '') ?: '');
            if ($content === '') {
                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'Reponse Gemini vide.',
                ];
            }

            $parsed = json_decode($content, true);
            if (!is_array($parsed)) {
                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'JSON Gemini invalide.',
                ];
            }

            $rankedIds = is_array($parsed['ranked_ids'] ?? null) ? $parsed['ranked_ids'] : [];
            $reasonMap = is_array($parsed['reasons'] ?? null) ? $parsed['reasons'] : [];
            if ($rankedIds === []) {
                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'Aucun ranked_ids retourne par Gemini.',
                ];
            }

            $byId = [];
            foreach ($candidates as $item) {
                $produit = $item['produit'];
                if (!method_exists($produit, 'getId')) {
                    continue;
                }
                $id = (int) ($produit->getId() ?? 0);
                if ($id > 0) {
                    $byId[$id] = $item;
                }
            }

            $result = [];
            foreach ($rankedIds as $idRaw) {
                $id = (int) $idRaw;
                if ($id <= 0 || !isset($byId[$id])) {
                    continue;
                }

                $item = $byId[$id];
                $aiReason = trim((string) ($reasonMap[(string) $id] ?? ''));
                if ($aiReason !== '') {
                    $item['reason'] = $aiReason;
                }
                $result[] = $item;

                if (count($result) >= $limit) {
                    break;
                }
            }

            if ($result !== []) {
                return [
                    'items' => $result,
                    'used_ai' => true,
                    'debug_reason' => '',
                ];
            }
        } catch (\Throwable $e) {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'Exception Gemini: ' . $e->getMessage(),
            ];
        }

        return [
            'items' => array_slice($candidates, 0, $limit),
            'used_ai' => false,
            'debug_reason' => 'Fallback V1 sans detail.',
        ];
    }

    /**
     * @param array<int, array{produit: object, score: float, reason: string}> $candidates
     * @return array{items: array<int, array{produit: object, score: float, reason: string}>, used_ai: bool, debug_reason: string}
     */
    private function rerankWithOpenAi(array $candidates, ?User $user, int $limit): array
    {
        $apiKey = $this->readEnv('OPENAI_API_KEY', '');
        if ($apiKey === '') {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'OPENAI_API_KEY manquante.',
            ];
        }

        $payloadCandidates = [];
        foreach ($candidates as $item) {
            $produit = $item['produit'];
            if (!method_exists($produit, 'getId')) {
                continue;
            }

            $payloadCandidates[] = [
                'id' => (int) ($produit->getId() ?? 0),
                'nom' => method_exists($produit, 'getNom') ? (string) ($produit->getNom() ?? '') : '',
                'categorie' => method_exists($produit, 'getCategorie') ? (string) ($produit->getCategorie() ?? '') : '',
                'type' => method_exists($produit, 'getType') ? (string) ($produit->getType() ?? '') : '',
                'prix' => method_exists($produit, 'getPrix') ? (float) ($produit->getPrix() ?? 0) : 0.0,
                'score_v1' => (float) ($item['score'] ?? 0),
                'reason_v1' => (string) ($item['reason'] ?? ''),
            ];
        }

        if ($payloadCandidates === []) {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'Candidats invalides pour le reranking AI.',
            ];
        }

        $email = $user?->getUserIdentifier() ?? 'guest';
        $model = $this->readEnv('OPENAI_MODEL', 'gpt-4o-mini');

        $system = 'Tu es un moteur de classement de produits ecommerce. Retourne UNIQUEMENT du JSON valide.';
        $userPrompt = json_encode([
            'task' => 'Reranker les candidats pour maximiser la probabilite d\'achat en preservant la diversite.',
            'max_results' => $limit,
            'user' => [
                'identifier' => $email,
            ],
            'candidates' => $payloadCandidates,
            'output_schema' => [
                'ranked_ids' => [1, 2, 3],
                'reasons' => [
                    '1' => 'raison courte en francais',
                ],
            ],
            'rules' => [
                'Utilise UNIQUEMENT les ids de candidats.',
                'Prefere les produits en stock et a fort potentiel.',
                'Retourne au plus max_results ids.',
                'Raison par id: 12 mots maximum.',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($userPrompt) || $userPrompt === '') {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'Prompt AI vide.',
            ];
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $model,
                    'temperature' => 0.2,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'response_format' => ['type' => 'json_object'],
                ],
                'timeout' => 8.0,
            ]);

            $payload = $response->toArray(false);
            $content = (string) ($payload['choices'][0]['message']['content'] ?? '');
            if ($content === '') {
                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'Reponse OpenAI vide.',
                ];
            }

            $parsed = json_decode($content, true);
            if (!is_array($parsed)) {
                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'JSON OpenAI invalide.',
                ];
            }

            $rankedIds = is_array($parsed['ranked_ids'] ?? null) ? $parsed['ranked_ids'] : [];
            $reasonMap = is_array($parsed['reasons'] ?? null) ? $parsed['reasons'] : [];
            if ($rankedIds === []) {
                return [
                    'items' => array_slice($candidates, 0, $limit),
                    'used_ai' => false,
                    'debug_reason' => 'Aucun ranked_ids retourne par OpenAI.',
                ];
            }

            $byId = [];
            foreach ($candidates as $item) {
                $produit = $item['produit'];
                if (!method_exists($produit, 'getId')) {
                    continue;
                }
                $id = (int) ($produit->getId() ?? 0);
                if ($id > 0) {
                    $byId[$id] = $item;
                }
            }

            $result = [];
            foreach ($rankedIds as $idRaw) {
                $id = (int) $idRaw;
                if ($id <= 0 || !isset($byId[$id])) {
                    continue;
                }

                $item = $byId[$id];
                $aiReason = trim((string) ($reasonMap[(string) $id] ?? ''));
                if ($aiReason !== '') {
                    $item['reason'] = $aiReason;
                }
                $result[] = $item;

                if (count($result) >= $limit) {
                    break;
                }
            }

            if ($result !== []) {
                return [
                    'items' => $result,
                    'used_ai' => true,
                    'debug_reason' => '',
                ];
            }
        } catch (\Throwable $e) {
            return [
                'items' => array_slice($candidates, 0, $limit),
                'used_ai' => false,
                'debug_reason' => 'Exception OpenAI: ' . $e->getMessage(),
            ];
        }

        return [
            'items' => array_slice($candidates, 0, $limit),
            'used_ai' => false,
            'debug_reason' => 'Fallback V1 sans detail.',
        ];
    }

    private function isEnabled(): bool
    {
        $flag = strtolower($this->readEnv('AI_RECO_ENABLED', '0'));

        return in_array($flag, ['1', 'true', 'yes', 'on'], true);
    }

    private function readEnv(string $key, string $default = ''): string
    {
        $value = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null) {
            return $default;
        }

        return (string) $value;
    }
}
