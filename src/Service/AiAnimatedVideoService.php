<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class AiAnimatedVideoService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
    }

    /**
     * @return array{ok:bool,message:string,fileName:?string,script:?string}
     */
    public function generateVideo(string $title, string $teacherDescription): array
    {
        // AI + TTS + ffmpeg can take longer than default PHP limit (30s).
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        @ini_set('max_execution_time', '300');

        $apiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? $_SERVER['OPENAI_API_KEY'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'OPENAI_API_KEY manquante.', 'fileName' => null, 'script' => null];
        }

        $ffmpeg = trim((string) ($_ENV['FFMPEG_PATH'] ?? $_SERVER['FFMPEG_PATH'] ?? 'ffmpeg'));
        if (!$this->isBinaryAvailable($ffmpeg)) {
            return ['ok' => false, 'message' => 'ffmpeg introuvable sur le serveur.', 'fileName' => null, 'script' => null];
        }
        $ffprobe = trim((string) ($_ENV['FFPROBE_PATH'] ?? $_SERVER['FFPROBE_PATH'] ?? 'ffprobe'));

        $script = $this->generateNarrationScript($apiKey, $title, $teacherDescription);
        if ($script === null) {
            return ['ok' => false, 'message' => 'Impossible de generer le script IA.', 'fileName' => null, 'script' => null];
        }

        $tmpDir = $this->projectDir . '/var/tmp';
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }
        $audioPath = $tmpDir . '/ai_video_' . uniqid('', true) . '.mp3';

        if (!$this->generateSpeech($apiKey, $script, $audioPath)) {
            return ['ok' => false, 'message' => 'Impossible de generer la voix IA.', 'fileName' => null, 'script' => $script];
        }

        $uploadDir = $this->projectDir . '/public/uploads/videos';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $safeTitle = preg_replace('/[^A-Za-z0-9_-]+/', '_', $title) ?: 'video_ia';
        $fileName = 'ai_' . uniqid() . '_' . trim((string) $safeTitle, '_') . '.mp4';
        $outputPath = $uploadDir . '/' . $fileName;

        $imagePaths = $this->downloadRelatedImages($title . ' ' . $teacherDescription, $tmpDir);
        $process = $this->buildVideoRenderProcess($ffmpeg, $ffprobe, $imagePaths, $audioPath, $outputPath, $title);
        $process->setTimeout(240);
        $process->run();

        foreach ($imagePaths as $imagePath) {
            @unlink($imagePath);
        }
        @unlink($audioPath);

        if (!$process->isSuccessful() || !is_file($outputPath) || (filesize($outputPath) ?: 0) < 1024) {
            return ['ok' => false, 'message' => 'Echec de rendu video (ffmpeg).', 'fileName' => null, 'script' => $script];
        }

        return ['ok' => true, 'message' => 'Video IA generee avec succes.', 'fileName' => $fileName, 'script' => $script];
    }

    private function generateNarrationScript(string $apiKey, string $title, string $description): ?string
    {
        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => trim((string) ($_ENV['OPENAI_MODEL'] ?? $_SERVER['OPENAI_MODEL'] ?? 'gpt-4o-mini')),
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Tu ecris un script de narration pedagogique en francais, clair et naturel.',
                        ],
                        [
                            'role' => 'user',
                            'content' => "Titre: {$title}\nDescription enseignant: {$description}\n"
                                . 'Genere un texte de narration de 90 a 140 mots, ton enseignant, sans listes.',
                        ],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 260,
                ],
                'timeout' => 60,
            ]);
            $data = $response->toArray(false);
            $content = trim((string) ($data['choices'][0]['message']['content'] ?? ''));
            return $content !== '' ? $content : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function generateSpeech(string $apiKey, string $script, string $outputPath): bool
    {
        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/audio/speech', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => trim((string) ($_ENV['OPENAI_TTS_MODEL'] ?? $_SERVER['OPENAI_TTS_MODEL'] ?? 'gpt-4o-mini-tts')),
                    'voice' => trim((string) ($_ENV['OPENAI_TTS_VOICE'] ?? $_SERVER['OPENAI_TTS_VOICE'] ?? 'alloy')),
                    'input' => $script,
                    'format' => 'mp3',
                ],
                'timeout' => 120,
            ]);

            $audioContent = $response->getContent(false);
            if ($audioContent === '') {
                return false;
            }

            file_put_contents($outputPath, $audioContent);
            return is_file($outputPath) && filesize($outputPath) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function isBinaryAvailable(string $binary): bool
    {
        $process = new Process([$binary, '-version']);
        $process->setTimeout(10);
        $process->run();

        return $process->isSuccessful();
    }

    private function escapeForDrawText(string $text): string
    {
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace(':', '\:', $text);
        $text = str_replace("'", "\\'", $text);
        $text = str_replace(["\r", "\n"], ' ', $text);
        return trim($text);
    }

    /**
     * @return list<string>
     */
    private function downloadRelatedImages(string $text, string $tmpDir): array
    {
        $terms = $this->extractKeywords($text);
        $images = [];
        $idx = 0;

        foreach ($terms as $term) {
            if (count($images) >= 3) {
                break;
            }
            $idx++;
            $path = $tmpDir . '/ai_img_' . uniqid('', true) . '_' . $idx . '.jpg';
            if ($this->downloadImageByTerm($term, $path)) {
                $images[] = $path;
            } else {
                @unlink($path);
            }
        }

        return $images;
    }

    /**
     * @return list<string>
     */
    private function extractKeywords(string $text): array
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9\\s]/', ' ', $text));
        $parts = preg_split('/\\s+/', $clean) ?: [];
        $stop = [
            'avec','sans','pour','dans','cours','chapitre','video','explication','enseignant','texte',
            'the','and','for','with','that','this','from','des','les','une','est','sur','du','de','la',
        ];

        $keywords = [];
        foreach ($parts as $word) {
            $word = trim($word);
            if (strlen($word) < 4 || in_array($word, $stop, true)) {
                continue;
            }
            if (!in_array($word, $keywords, true)) {
                $keywords[] = $word;
            }
            if (count($keywords) >= 6) {
                break;
            }
        }

        if ($keywords === []) {
            return ['education', 'learning', 'students'];
        }

        return $keywords;
    }

    private function downloadImageByTerm(string $term, string $targetPath): bool
    {
        $urls = [
            'https://source.unsplash.com/1280x720/?' . rawurlencode($term),
            'https://loremflickr.com/1280/720/' . rawurlencode($term),
        ];

        foreach ($urls as $url) {
            try {
                $response = $this->httpClient->request('GET', $url, ['timeout' => 25, 'max_redirects' => 5]);
                if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                    continue;
                }
                $content = $response->getContent(false);
                if ($content === '' || strlen($content) < 20_000) {
                    continue;
                }
                file_put_contents($targetPath, $content);
                if (is_file($targetPath) && (filesize($targetPath) ?: 0) > 20_000) {
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return false;
    }

    /**
     * @param list<string> $imagePaths
     */
    private function buildVideoRenderProcess(
        string $ffmpeg,
        string $ffprobe,
        array $imagePaths,
        string $audioPath,
        string $outputPath,
        string $title
    ): Process {
        $videoText = 'Video IA - ' . trim((string) $title);
        $drawText = $this->escapeForDrawText($videoText);
        $overlay = "drawbox=x=60:y=560:w=1160:h=120:color=black@0.45:t=fill,"
            . "drawtext=text='{$drawText}':x=(w-text_w)/2:y=602:fontsize=38:fontcolor=white";

        if ($imagePaths === []) {
            return new Process([
                $ffmpeg,
                '-y',
                '-f', 'lavfi',
                '-i', 'testsrc2=size=1280x720:rate=30',
                '-i', $audioPath,
                '-shortest',
                '-vf', $overlay,
                '-c:v', 'libx264',
                '-pix_fmt', 'yuv420p',
                '-c:a', 'aac',
                '-movflags', '+faststart',
                $outputPath,
            ]);
        }

        $duration = $this->probeAudioDuration($ffprobe, $audioPath);
        $count = max(1, count($imagePaths));
        $segment = max(4.0, $duration / $count);

        $cmd = [$ffmpeg, '-y'];
        foreach ($imagePaths as $img) {
            $cmd[] = '-loop';
            $cmd[] = '1';
            $cmd[] = '-t';
            $cmd[] = number_format($segment, 2, '.', '');
            $cmd[] = '-i';
            $cmd[] = $img;
        }
        $cmd[] = '-i';
        $cmd[] = $audioPath;

        $filterParts = [];
        $concatInputs = '';
        foreach ($imagePaths as $i => $unused) {
            $filterParts[] = sprintf('[%d:v]scale=1280:720,format=yuv420p,%s[v%d]', $i, $overlay, $i);
            $concatInputs .= '[v' . $i . ']';
        }
        $filterParts[] = $concatInputs . 'concat=n=' . count($imagePaths) . ':v=1:a=0[vout]';
        $filterComplex = implode(';', $filterParts);

        $cmd[] = '-filter_complex';
        $cmd[] = $filterComplex;
        $cmd[] = '-map';
        $cmd[] = '[vout]';
        $cmd[] = '-map';
        $cmd[] = count($imagePaths) . ':a';
        $cmd[] = '-shortest';
        $cmd[] = '-c:v';
        $cmd[] = 'libx264';
        $cmd[] = '-pix_fmt';
        $cmd[] = 'yuv420p';
        $cmd[] = '-c:a';
        $cmd[] = 'aac';
        $cmd[] = '-movflags';
        $cmd[] = '+faststart';
        $cmd[] = $outputPath;

        return new Process($cmd);
    }

    private function probeAudioDuration(string $ffprobe, string $audioPath): float
    {
        if (!$this->isBinaryAvailable($ffprobe)) {
            return 30.0;
        }

        $process = new Process([
            $ffprobe,
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $audioPath,
        ]);
        $process->setTimeout(10);
        $process->run();
        if (!$process->isSuccessful()) {
            return 30.0;
        }

        $duration = (float) trim($process->getOutput());
        return $duration > 1 ? $duration : 30.0;
    }
}
