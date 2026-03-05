<?php
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

require __DIR__ . '/../vendor/autoload.php';

// args: email path
$email = $argv[1] ?? null;
$path = $argv[2] ?? '/';
if (!$email) {
    echo "Usage: php simulate_request.php <email> <path>\n";
    exit(1);
}
$dbEnv = getenv('DATABASE_URL');
if (!$dbEnv) {
    $projectDir = realpath(__DIR__ . '/..');
    $sqlite = 'sqlite:///' . str_replace('\\', '/', $projectDir) . '/var/testdb.sqlite';
    putenv('DATABASE_URL=' . $sqlite);
    $_ENV['DATABASE_URL'] = $sqlite;
}

$kernel = new \App\Kernel('dev', true);
$kernel->boot();
$container = $kernel->getContainer();

$em = $container->get('doctrine')->getManager();
$user = $em->getRepository(App\Entity\User::class)->findOneBy(['email' => $email]);
if (!$user) {
    echo "User not found: $email\n";
    exit(1);
}

$session = new Session(new MockArraySessionStorage());
$session->start();

$token = new UsernamePasswordToken($user, null, 'main', $user->getRoles());
$session->set('_security_main', serialize($token));

$request = Request::create($path, 'GET', [], [], [], ['HTTP_HOST' => '127.0.0.1']);
$request->setSession($session);

$response = $kernel->handle($request);

echo "Status: " . $response->getStatusCode() . "\n";
echo "--- Body start ---\n";
echo mb_substr($response->getContent(), 0, 8000);
echo "\n--- Body end ---\n";

$kernel->terminate($request, $response);
