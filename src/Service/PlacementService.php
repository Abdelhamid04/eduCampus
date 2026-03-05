<?php

namespace App\Service;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PlacementService
{
    private string $questionsPath;
    private string $questionsAdditionalPath;
    private string $resultsPath;
    private Filesystem $fs;
    private ?ManagerRegistry $doctrine = null;
    private HttpClientInterface $httpClient;
    private string $openAiApiKey;
    private string $openAiModel;
    private string $openAiCaFile;
    private bool $openAiInsecure;
    private ?string $lastGenerationError = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] string $projectDir,
        HttpClientInterface $httpClient,
        ?ManagerRegistry $doctrine = null
    ) {
        $this->doctrine = $doctrine;
        $this->httpClient = $httpClient;
        $this->openAiApiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? $_SERVER['OPENAI_API_KEY'] ?? ''));
        $this->openAiModel = trim((string) ($_ENV['OPENAI_MODEL'] ?? $_SERVER['OPENAI_MODEL'] ?? 'gpt-4o-mini'));
        $this->openAiCaFile = trim((string) ($_ENV['OPENAI_CA_FILE'] ?? $_SERVER['OPENAI_CA_FILE'] ?? ''));
        $insecure = strtolower(trim((string) ($_ENV['OPENAI_INSECURE'] ?? $_SERVER['OPENAI_INSECURE'] ?? '')));
        $this->openAiInsecure = in_array($insecure, ['1', 'true', 'yes', 'on'], true);

        $this->questionsPath = $projectDir . '/data/placement/questions.csv';
        $this->questionsAdditionalPath = $projectDir . '/data/placement/questions_additional.csv';
        $this->resultsPath = $projectDir . '/data/placement/results.csv';
        $this->fs = new Filesystem();

        if (!$this->fs->exists(dirname($this->resultsPath))) {
            $this->fs->mkdir(dirname($this->resultsPath));
        }

        if (!$this->fs->exists($this->resultsPath)) {
            file_put_contents($this->resultsPath, "email,score,taken_at\n");
        }
    }

    public function getQuestions(): array
    {
        $this->lastGenerationError = null;
        $aiQuestions = $this->generateQuestionsFromAi();
        if (count($aiQuestions) >= 20) {
            return $this->shuffleQuestions(array_slice($aiQuestions, 0, 20));
        }

        $fallbackQuestions = $this->loadFallbackQuestions();
        $questions = $this->mergeQuestions($aiQuestions, $fallbackQuestions, 20);
        if (count($questions) >= 20) {
            return $this->shuffleQuestions(array_slice($questions, 0, 20));
        }

        if (count($questions) > 0) {
            return $this->shuffleQuestions($questions);
        }

        if ($this->lastGenerationError === null) {
            $this->lastGenerationError = 'Generation IA vide et aucune question locale exploitable.';
        }

        return [];
    }

    public function getLastGenerationError(): ?string
    {
        return $this->lastGenerationError;
    }

    public function hasTaken(string $email): bool
    {
        if ($this->doctrine) {
            $userRepo = $this->doctrine->getRepository(\App\Entity\User::class);
            $user = $userRepo->findOneBy(['email' => $email]);
            if ($user) {
                $repo = $this->doctrine->getRepository(\App\Entity\PlacementResult::class);
                $found = $repo->findOneBy(['user' => $user]);
                return (bool) $found;
            }

            return false;
        }

        $handle = fopen($this->resultsPath, 'r');
        if (!$handle) {
            return false;
        }

        fgetcsv($handle, 0, ',', '"', '\\');
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if (isset($row[0]) && strtolower($row[0]) === strtolower($email)) {
                fclose($handle);
                return true;
            }
        }

        fclose($handle);
        return false;
    }

    public function gradeAndSave(string $email, array $answers, ?array $questions = null): array
    {
        $questions = $questions ?? $this->getQuestions();
        $byLang = [];

        foreach ($questions as $index => $q) {
            $qid = (string) ($q['id'] ?? $index);
            $lang = $q['language'] ?? 'english';
            $byLang[$lang]['total'] = ($byLang[$lang]['total'] ?? 0) + 1;

            $correct = $q['correct'] ?? '';
            $given = $answers[$qid] ?? null;
            if ($given !== null && trim((string) $given) === trim((string) $correct)) {
                $byLang[$lang]['correct'] = ($byLang[$lang]['correct'] ?? 0) + 1;
            }
        }

        $resultSummary = ['overall_percent' => 0, 'languages' => []];
        $totalQuestions = array_sum(array_column($byLang, 'total')) ?: 1;
        $totalCorrect = 0;

        foreach ($byLang as $lang => $data) {
            $total = $data['total'] ?? 0;
            $correct = $data['correct'] ?? 0;
            $percent = $total > 0 ? (int) round(($correct / $total) * 100) : 0;
            $level = $this->mapPercentToLevel($percent);

            $resultSummary['languages'][$lang] = [
                'percent' => $percent,
                'level' => $level,
                'total' => $total,
                'correct' => $correct,
            ];
            $totalCorrect += $correct;
        }

        $resultSummary['overall_percent'] = (int) round(($totalCorrect / $totalQuestions) * 100);

        if ($this->doctrine) {
            $em = $this->doctrine->getManager();
            $userRepo = $this->doctrine->getRepository(\App\Entity\User::class);
            $user = $userRepo->findOneBy(['email' => $email]);

            foreach ($resultSummary['languages'] as $lang => $info) {
                $res = new \App\Entity\PlacementResult();
                if ($user) {
                    $res->setUser($user);
                }
                $res->setLanguage((string) $lang);
                $res->setScore((int) $info['percent']);
                $res->setLevelEstimated((string) $info['level']);
                $em->persist($res);
            }
            $em->flush();
        } else {
            foreach ($resultSummary['languages'] as $lang => $info) {
                $line = sprintf(
                    "%s,%s,%d,%s,%s\n",
                    $email,
                    $lang,
                    $info['percent'],
                    $info['level'],
                    (new \DateTimeImmutable())->format('c')
                );
                file_put_contents($this->resultsPath, $line, FILE_APPEND | LOCK_EX);
            }
        }

        return $resultSummary;
    }

    private function generateQuestionsFromAi(): array
    {
        // Ensure the PHP process has enough time to wait for OpenAI responses.
        // Some environments limit execution to 30s by default; increase to 2 minutes.
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        @ini_set('max_execution_time', '120');

        if ($this->openAiApiKey === '') {
            $this->lastGenerationError = 'OPENAI_API_KEY est manquante.';
            return [];
        }

        $nonce = (string) microtime(true);
        $payload = [
            'model' => $this->openAiModel,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You generate CEFR language placement multiple-choice questions. Return strict JSON only.',
                ],
                [
                    'role' => 'user',
                    'content' => 'Generate exactly 20 questions: 10 in english and 10 in french. '
                        . 'Output JSON object with key "questions" (array). '
                        . 'Each item keys: question, option_1, option_2, option_3, option_4, correct, level, language. '
                        . 'Rules: correct must exactly match one option; level must be one of A1,A2,B1,B2,C1,C2; language must be "english" or "french". '
                        . 'Use different question wording and topics than your previous outputs. '
                        . 'No markdown, no extra text. '
                        . 'Nonce: ' . $nonce,
                ],
            ],
            'temperature' => 1.0,
            'max_tokens' => 1800,
        ];

        try {
            $data = $this->callOpenAi($payload);
            if (!is_array($data)) {
                return [];
            }

            $content = $data['choices'][0]['message']['content'] ?? '';
            if (!is_string($content) || trim($content) === '') {
                $this->lastGenerationError = 'Reponse OpenAI vide.';
                return [];
            }

            $content = trim($content);
            if (str_starts_with($content, '```')) {
                $content = preg_replace('/^```[a-zA-Z]*\s*/', '', $content) ?? $content;
                $content = preg_replace('/\s*```$/', '', $content) ?? $content;
            }

            $parsed = json_decode($content, true);
            if (!is_array($parsed)) {
                $this->lastGenerationError = 'JSON OpenAI invalide.';
                return [];
            }

            $rawQuestions = $parsed['questions'] ?? $parsed['data']['questions'] ?? null;
            if (!is_array($rawQuestions)) {
                $this->lastGenerationError = 'Format JSON inattendu: tableau "questions" introuvable.';
                return [];
            }

            $normalized = $this->normalizeAiQuestions($rawQuestions);
            if (count($normalized) < 5) {
                $this->lastGenerationError = 'Questions insuffisantes apres normalisation.';
                return [];
            }

            return $normalized;
        } catch (\Throwable $e) {
            $this->lastGenerationError = 'Exception OpenAI: ' . $e->getMessage();
            return [];
        }
    }

    private function callOpenAi(array $payload): ?array
    {
        if (function_exists('curl_init')) {
            return $this->callOpenAiWithCurl($payload);
        }

        return $this->callOpenAiWithHttpClient($payload);
    }

    private function callOpenAiWithCurl(array $payload): ?array
    {
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        if ($ch === false) {
            $this->lastGenerationError = 'cURL indisponible.';
            return null;
        }

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if (!is_string($jsonPayload)) {
            $this->lastGenerationError = 'Payload JSON invalide.';
            curl_close($ch);
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->openAiApiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT_MS => 10000,
            CURLOPT_TIMEOUT_MS => 60000,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ]);

        if ($this->openAiCaFile !== '') {
            if (!is_file($this->openAiCaFile) || !is_readable($this->openAiCaFile)) {
                $this->lastGenerationError = 'OPENAI_CA_FILE introuvable ou non lisible: ' . $this->openAiCaFile;
                curl_close($ch);
                return null;
            }
            curl_setopt($ch, CURLOPT_CAINFO, $this->openAiCaFile);
        } elseif ($this->openAiInsecure) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $this->lastGenerationError = 'cURL OpenAI: ' . curl_error($ch);
            curl_close($ch);
            return null;
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status < 200 || $status >= 300) {
            $this->lastGenerationError = 'OpenAI HTTP ' . $status . ' (cURL).';
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->lastGenerationError = 'JSON OpenAI invalide (cURL).';
            return null;
        }

        return $decoded;
    }

    private function callOpenAiWithHttpClient(array $payload): ?array
    {
        try {
            $options = [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->openAiApiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => $payload,
                'timeout' => 30,
                'max_duration' => 60,
            ];
            if ($this->openAiCaFile !== '') {
                $options['cafile'] = $this->openAiCaFile;
            } elseif ($this->openAiInsecure) {
                $options['verify_peer'] = false;
                $options['verify_host'] = false;
            }

            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', $options);

            $statusCode = $response->getStatusCode();
            if ($statusCode < 200 || $statusCode >= 300) {
                $this->lastGenerationError = 'OpenAI HTTP ' . $statusCode . '.';
                return null;
            }

            $data = $response->toArray(false);
            if (!is_array($data)) {
                $this->lastGenerationError = 'Reponse OpenAI invalide.';
                return null;
            }

            return $data;
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $netErrors = [
                'Failed to open stream',
                'fopen(',
                'Connection refused',
                'cURL error',
                'Could not resolve host',
            ];

            $isNet = false;
            foreach ($netErrors as $word) {
                if (stripos($msg, $word) !== false) {
                    $isNet = true;
                    break;
                }
            }

            if ($isNet) {
                $this->lastGenerationError = "Impossible de contacter l'API OpenAI (erreur réseau). Détail: " . $msg;
            } else {
                $this->lastGenerationError = 'OpenAI client error: ' . $msg;
            }

            return null;
        }
    }

    private function normalizeAiQuestions(array $rawQuestions): array
    {
        $normalized = [];
        $allowedLevels = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];
        $allowedLanguages = ['english', 'french'];

        foreach ($rawQuestions as $idx => $q) {
            if (!is_array($q)) {
                continue;
            }

            $question = trim((string) ($q['question'] ?? ''));
            $option1 = trim((string) ($q['option_1'] ?? ''));
            $option2 = trim((string) ($q['option_2'] ?? ''));
            $option3 = trim((string) ($q['option_3'] ?? ''));
            $option4 = trim((string) ($q['option_4'] ?? ''));
            $correct = trim((string) ($q['correct'] ?? ''));
            $level = strtoupper(trim((string) ($q['level'] ?? 'A1')));
            $language = strtolower(trim((string) ($q['language'] ?? 'english')));

            if ($question === '' || $option1 === '' || $option2 === '' || $option3 === '' || $option4 === '' || $correct === '') {
                continue;
            }

            $options = [$option1, $option2, $option3, $option4];
            if (!in_array($correct, $options, true)) {
                $k = strtolower($correct);
                $map = [
                    '1' => $option1,
                    '2' => $option2,
                    '3' => $option3,
                    '4' => $option4,
                    'a' => $option1,
                    'b' => $option2,
                    'c' => $option3,
                    'd' => $option4,
                    'option_1' => $option1,
                    'option_2' => $option2,
                    'option_3' => $option3,
                    'option_4' => $option4,
                ];
                if (isset($map[$k])) {
                    $correct = $map[$k];
                }
            }

            if (!in_array($correct, $options, true)) {
                continue;
            }

            if (!in_array($level, $allowedLevels, true)) {
                $level = 'A1';
            }
            if (!in_array($language, $allowedLanguages, true)) {
                $language = 'english';
            }

            $normalized[] = [
                'id' => (string) ($idx + 1),
                'question' => $question,
                'option_1' => $option1,
                'option_2' => $option2,
                'option_3' => $option3,
                'option_4' => $option4,
                'correct' => $correct,
                'level' => $level,
                'language' => $language,
            ];
        }

        return $normalized;
    }

    private function mapPercentToLevel(int $percent): string
    {
        if ($percent >= 90) {
            return 'C2';
        }
        if ($percent >= 80) {
            return 'C1';
        }
        if ($percent >= 70) {
            return 'B2';
        }
        if ($percent >= 60) {
            return 'B1';
        }
        if ($percent >= 50) {
            return 'A2';
        }

        return 'A1';
    }

    private function mergeQuestions(array $primary, array $fallback, int $limit): array
    {
        $merged = [];
        $seen = [];

        foreach ([$primary, $fallback] as $source) {
            foreach ($source as $q) {
                if (!is_array($q)) {
                    continue;
                }
                $hash = strtolower(trim((string) ($q['question'] ?? '')));
                if ($hash === '' || isset($seen[$hash])) {
                    continue;
                }
                $seen[$hash] = true;
                $merged[] = $q;

                if (count($merged) >= $limit) {
                    return $this->reindexQuestions($merged);
                }
            }
        }

        return $this->reindexQuestions($merged);
    }

    private function reindexQuestions(array $questions): array
    {
        $indexed = [];
        foreach (array_values($questions) as $idx => $q) {
            $q['id'] = (string) ($idx + 1);
            $indexed[] = $q;
        }

        return $indexed;
    }

    private function loadFallbackQuestions(): array
    {
        $all = [];

        foreach ([$this->questionsAdditionalPath, $this->questionsPath] as $path) {
            if (!$this->fs->exists($path)) {
                continue;
            }

            $handle = fopen($path, 'r');
            if (!$handle) {
                continue;
            }

            $header = fgetcsv($handle, 0, ',', '"', '\\');
            if (!is_array($header)) {
                fclose($handle);
                continue;
            }

            $headerMap = [];
            foreach ($header as $i => $name) {
                $key = strtolower(trim((string) $name));
                if ($key !== '') {
                    $headerMap[$key] = $i;
                }
            }

            while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                if (!is_array($row)) {
                    continue;
                }

                $question = trim((string) ($row[$headerMap['question'] ?? -1] ?? ''));
                $option1 = trim((string) ($row[$headerMap['option_1'] ?? -1] ?? ''));
                $option2 = trim((string) ($row[$headerMap['option_2'] ?? -1] ?? ''));
                $option3 = trim((string) ($row[$headerMap['option_3'] ?? -1] ?? ''));
                $option4 = trim((string) ($row[$headerMap['option_4'] ?? -1] ?? ''));
                $correct = trim((string) ($row[$headerMap['correct'] ?? -1] ?? ''));

                if ($question === '' || $option1 === '' || $option2 === '' || $option3 === '' || $option4 === '' || $correct === '') {
                    continue;
                }

                $level = strtoupper(trim((string) ($row[$headerMap['level'] ?? -1] ?? 'A1')));
                if (!in_array($level, ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'], true)) {
                    $level = 'A1';
                }

                $language = strtolower(trim((string) ($row[$headerMap['language'] ?? -1] ?? 'english')));
                if (!in_array($language, ['english', 'french'], true)) {
                    $language = 'english';
                }

                $options = [$option1, $option2, $option3, $option4];
                if (!in_array($correct, $options, true)) {
                    continue;
                }

                $all[] = [
                    'id' => '',
                    'question' => $question,
                    'option_1' => $option1,
                    'option_2' => $option2,
                    'option_3' => $option3,
                    'option_4' => $option4,
                    'correct' => $correct,
                    'level' => $level,
                    'language' => $language,
                ];
            }

            fclose($handle);
        }

        return $this->reindexQuestions($all);
    }

    private function shuffleQuestions(array $questions): array
    {
        $items = array_values($questions);
        if (count($items) > 1) {
            shuffle($items);
        }

        return $this->reindexQuestions($items);
    }
}
