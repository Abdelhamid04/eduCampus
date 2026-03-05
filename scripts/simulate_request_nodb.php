<?php
require __DIR__ . '/../vendor/autoload.php';

// args: email subject
$email = $argv[1] ?? null;
$subject = $argv[2] ?? 'math';
if (!$email) {
    echo "Usage: php simulate_request_nodb.php <email> <subject>\n";
    exit(1);
}

$projectDir = realpath(__DIR__ . '/..');
$service = new App\Service\ExamService($projectDir);

if ($service->hasPassed($email, $subject)) {
    $last = $service->getLastRecord($email, $subject);
    echo "User $email has passed $subject.\n";
    echo "Certificate: " . ($last['certificate_path'] ?? '') . "\n";
} else {
    $remaining = $service->remainingAttempts($email, $subject);
    echo "User $email has NOT passed $subject. Remaining attempts: $remaining\n";
}
