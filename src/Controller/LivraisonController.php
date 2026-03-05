<?php

namespace App\Controller;

use App\Entity\Livraison;
use App\Form\LivraisonType;
use App\Repository\LivraisonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twilio\Rest\Client;

#[Route('/livraison')]
final class LivraisonController extends AbstractController
{
    #[Route(name: 'app_livraison_index', methods: ['GET'])]
    public function index(Request $request, LivraisonRepository $livraisonRepository): Response
    {
        $page = (int) $request->query->get('page', 1);
        $limit = 10;
        $result = $livraisonRepository->findPaginatedWithCommande($page, $limit);

        return $this->render('livraison/index.html.twig', [
            'livraisons' => $result['items'],
            'total' => $result['total'],
            'pages' => $result['pages'],
            'current_page' => $result['current_page'],
        ]);
    }

    #[Route('/new', name: 'app_livraison_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $livraison = new Livraison();
        $now = new \DateTime();
        $livraison->setCreatedAt($now);
        $livraison->setUpdatedAt($now);
        $livraison->setStatusLivraison(Livraison::STATUS_EN_PREPARATION);

        $form = $this->createForm(LivraisonType::class, $livraison);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->syncLivraisonTimestamps($livraison);
            $entityManager->persist($livraison);
            $entityManager->flush();

            return $this->redirectToRoute('app_livraison_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('livraison/new.html.twig', [
            'livraison' => $livraison,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_livraison_show', methods: ['GET'])]
    public function show(Livraison $livraison): Response
    {
        return $this->render('livraison/show.html.twig', [
            'livraison' => $livraison,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_livraison_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Livraison $livraison, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(LivraisonType::class, $livraison, [
            'readonly_except_date' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->syncLivraisonTimestamps($livraison);
            $entityManager->flush();

            return $this->redirectToRoute('app_livraison_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('livraison/edit.html.twig', [
            'livraison' => $livraison,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_livraison_delete', methods: ['POST'])]
    public function delete(Request $request, Livraison $livraison, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$livraison->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($livraison);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_livraison_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/status/{status}', name: 'app_livraison_status', methods: ['POST'])]
    public function changeStatus(Request $request, Livraison $livraison, string $status, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('status'.$livraison->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Action non autorisee.');
            return $this->redirectToRoute('app_livraison_index');
        }

        $allowed = [
            Livraison::STATUS_LIVREE,
        ];

        if (!in_array($status, $allowed, true)) {
            $this->addFlash('error', 'Statut invalide.');
            return $this->redirectToRoute('app_livraison_index');
        }

        $livraison->setStatusLivraison($status);
        $this->syncLivraisonTimestamps($livraison);
        $entityManager->flush();

        $this->addFlash('success', 'Statut de livraison mis a jour.');

        return $this->redirectToRoute('app_livraison_index');
    }

    #[Route('/{id}/sms', name: 'app_livraison_sms', methods: ['POST'])]
    public function sendSms(Request $request, Livraison $livraison): Response
    {
        if (!$this->isCsrfTokenValid('sms'.$livraison->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Action non autorisee.');
            return $this->redirectToRoute('app_livraison_index');
        }

        $phone = $this->normalizePhone((string) ($livraison->getPhoneNumber() ?? ''));
        if ($phone === '') {
            $this->addFlash('error', 'Numero client manquant pour cette livraison.');
            return $this->redirectToRoute('app_livraison_index');
        }

        $dateText = $livraison->getDateLivraison()
            ? $livraison->getDateLivraison()->format('Y-m-d H:i')
            : 'a planifier';

        $commandeId = $livraison->getCommande()?->getId();
        $message = sprintf(
            'Paiement confirme%s. Livraison: statut %s. Date prevue: %s.',
            $commandeId ? ' pour commande #'.$commandeId : '',
            (string) ($livraison->getStatusLivraison() ?? 'EN_PREPARATION'),
            $dateText
        );

        $smsEnabled = (string) ($_ENV['SMS_ENABLED'] ?? '0');
        if (!in_array($smsEnabled, ['1', 'true', 'on', 'yes'], true)) {
            $this->addFlash('error', 'SMS desactive (SMS_ENABLED=0).');
            return $this->redirectToRoute('app_livraison_index');
        }

        $sid = (string) ($_ENV['TWILIO_SID'] ?? '');
        $token = (string) ($_ENV['TWILIO_TOKEN'] ?? '');
        $from = $this->normalizePhone((string) ($_ENV['TWILIO_FROM'] ?? ''));
        if ($sid === '' || $token === '' || $from === '') {
            $this->addFlash('error', 'Configuration Twilio incomplete (SID/TOKEN/FROM).');
            return $this->redirectToRoute('app_livraison_index');
        }

        try {
            // Ensure cURL/OpenSSL can verify TLS by pointing to the project's CA bundle (dev machines)
            $projectDir = $this->getParameter('kernel.project_dir');
            $caFile = $projectDir . '/certs/cacert.pem';
            if (is_file($caFile) && is_readable($caFile)) {
                @ini_set('curl.cainfo', $caFile);
                @ini_set('openssl.cafile', $caFile);
                putenv('CURL_CA_BUNDLE=' . $caFile);
                putenv('SSL_CERT_FILE=' . $caFile);
            }

            // Prefer creating a CurlClient with an explicit CA bundle so Twilio's
            // HTTP client uses the project's certs on development machines.
            $curlOptions = [];
            if (is_file($caFile) && is_readable($caFile)) {
                $curlOptions[CURLOPT_CAINFO] = $caFile;
            }
            $curlClient = new \Twilio\Http\CurlClient($curlOptions);
            $client = new Client($sid, $token, null, null, $curlClient);
            $client->messages->create($phone, [
                'from' => $from,
                'body' => $message,
            ]);
            $this->addFlash('success', sprintf('SMS envoye a %s.', $phone));
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Echec envoi SMS: '.$e->getMessage());
        }

        return $this->redirectToRoute('app_livraison_index');
    }

    private function syncLivraisonTimestamps(Livraison $livraison): void
    {
        $now = new \DateTime();
        if ($livraison->getCreatedAt() === null) {
            $livraison->setCreatedAt($now);
        }
        $livraison->setUpdatedAt($now);

        $status = $livraison->getStatusLivraison();
        if ($status === Livraison::STATUS_EXPEDIEE && $livraison->getExpedieeAt() === null) {
            $livraison->setExpedieeAt($now);
        }
        if ($status === Livraison::STATUS_LIVREE && $livraison->getLivreeAt() === null) {
            $livraison->setLivreeAt($now);
        }
        if ($status === Livraison::STATUS_ANNULEE && $livraison->getAnnuleeAt() === null) {
            $livraison->setAnnuleeAt($now);
        }
    }

    private function normalizePhone(string $phone): string
    {
        $value = trim($phone);
        if ($value === '') {
            return '';
        }

        // Keep leading +, remove spaces and separators.
        $value = str_replace([' ', '-', '(', ')'], '', $value);
        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }
        if ($value !== '' && $value[0] !== '+') {
            // Default Tunisia country code if user entered a local number.
            $value = '+216'.$value;
        }

        return $value;
    }
}
