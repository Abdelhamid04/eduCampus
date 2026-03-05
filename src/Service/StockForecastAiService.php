<?php

namespace App\Service;

use App\Entity\LigneCommande;
use App\Entity\Produit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class StockForecastAiService
{
    private string $lastAiError = '';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @param array<int, Produit> $produits
     * @return array<int, array{
     *   stock:int,
     *   sold_30d:int,
     *   daily_avg:float,
     *   days_left:?float,
     *   risk_level:string,
     *   recommended_restock_qty:int,
     *   reason:string,
     *   source:string
     * }>
     */
    public function buildForProducts(array $produits, bool $useAi = false): array
    {
        if ($produits === []) {
            return [];
        }

        $ids = [];
        foreach ($produits as $produit) {
            $id = (int) ($produit->getId() ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }

        $sold30dByProduct = $this->fetchSoldByProduct($ids, 30);

        $result = [];
        foreach ($produits as $produit) {
            $id = (int) ($produit->getId() ?? 0);
            if ($id <= 0) {
                continue;
            }

            $stock = max(0, (int) ($produit->getStock() ?? 0));
            $sold30d = (int) ($sold30dByProduct[$id] ?? 0);
            $dailyAvg = $sold30d / 30.0;
            $daysLeft = $dailyAvg > 0.0 ? round($stock / $dailyAvg, 1) : null;

            $risk = 'LOW';
            if ($stock <= 0 || ($daysLeft !== null && $daysLeft <= 3.0)) {
                $risk = 'HIGH';
            } elseif ($daysLeft !== null && $daysLeft <= 7.0) {
                $risk = 'MEDIUM';
            }

            $restock = max(0, (int) ceil(($dailyAvg * 14) - $stock));
            if ($stock <= 0 && $restock === 0) {
                $restock = max(1, $sold30d > 0 ? (int) ceil($sold30d / 2) : 1);
            }

            $result[$id] = [
                'stock' => $stock,
                'sold_30d' => $sold30d,
                'daily_avg' => $dailyAvg,
                'days_left' => $daysLeft,
                'risk_level' => $risk,
                'recommended_restock_qty' => $restock,
                'reason' => $this->buildV1Reason($stock, $sold30d, $daysLeft),
                'source' => 'V1',
            ];
        }

        if (!$useAi || !$this->isAiEnabled()) {
            return $result;
        }

        return $this->applyAi($produits, $result);
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, int>
     */
    private function fetchSoldByProduct(array $ids, int $days): array
    {
        $since = (new \DateTimeImmutable())->modify(sprintf('-%d days', max(1, $days)));
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(l.produit) AS pid, COALESCE(SUM(l.quantite), 0) AS qty')
            ->from(LigneCommande::class, 'l')
            ->innerJoin('l.commande', 'c')
            ->where('IDENTITY(l.produit) IN (:ids)')
            ->andWhere('c.dateCommande >= :since')
            ->groupBy('pid')
            ->setParameter('ids', $ids)
            ->setParameter('since', $since)
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $id = (int) ($row['pid'] ?? 0);
            if ($id > 0) {
                $map[$id] = max(0, (int) ($row['qty'] ?? 0));
            }
        }

        return $map;
    }

    /**
     * @param array<int, Produit> $produits
     * @param array<int, array<string, mixed>> $base
     * @return array<int, array<string, mixed>>
     */
    private function applyAi(array $produits, array $base): array
    {
        $apiKey = $this->readEnv('OPENAI_API_KEY', '');
        if ($apiKey === '') {
            return $base;
        }

        $model = $this->readEnv('OPENAI_MODEL', 'gpt-4o-mini');
        $items = [];
        foreach ($produits as $produit) {
            $id = (int) ($produit->getId() ?? 0);
            if ($id <= 0 || !isset($base[$id])) {
                continue;
            }
            $items[] = [
                'id' => $id,
                'nom' => (string) ($produit->getNom() ?? ''),
                'stock' => (int) ($base[$id]['stock'] ?? 0),
                'sold_30d' => (int) ($base[$id]['sold_30d'] ?? 0),
                'risk_v1' => (string) ($base[$id]['risk_level'] ?? 'LOW'),
                'restock_v1' => (int) ($base[$id]['recommended_restock_qty'] ?? 0),
            ];
        }
        if ($items === []) {
            return $base;
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer '.$apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $model,
                    'temperature' => 0.2,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Retourne uniquement un JSON valide en francais.',
                        ],
                        [
                            'role' => 'user',
                            'content' => json_encode([
                                'tache' => 'Ajuster le risque de rupture et la quantite de reapprovisionnement.',
                                'sortie' => [
                                    'predictions' => [
                                        ['id' => 1, 'risk_level' => 'HIGH', 'recommended_restock_qty' => 10, 'reason' => 'raison en francais'],
                                    ],
                                ],
                                'niveaux' => ['LOW', 'MEDIUM', 'HIGH'],
                                'items' => $items,
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ],
                    ],
                    'response_format' => ['type' => 'json_object'],
                ],
                'timeout' => 30.0,
            ]);

            $payload = $response->toArray(false);
            $content = (string) ($payload['choices'][0]['message']['content'] ?? '');
            $decoded = json_decode($content, true);
            if (!is_array($decoded)) {
                $this->lastAiError = 'JSON OpenAI invalide pour la prevision de stock.';
                return $base;
            }

            $predictions = $decoded['predictions'] ?? [];
            if (!is_array($predictions)) {
                $this->lastAiError = 'Structure JSON OpenAI invalide (predictions manquantes).';
                return $base;
            }

            foreach ($predictions as $prediction) {
                if (!is_array($prediction)) {
                    continue;
                }
                $id = (int) ($prediction['id'] ?? 0);
                if ($id <= 0 || !isset($base[$id])) {
                    continue;
                }

                $risk = strtoupper((string) ($prediction['risk_level'] ?? ''));
                if (!in_array($risk, ['LOW', 'MEDIUM', 'HIGH'], true)) {
                    $risk = (string) $base[$id]['risk_level'];
                }

                $base[$id]['risk_level'] = $risk;
                $base[$id]['recommended_restock_qty'] = max(0, (int) ($prediction['recommended_restock_qty'] ?? $base[$id]['recommended_restock_qty']));
                $base[$id]['reason'] = trim((string) ($prediction['reason'] ?? '')) ?: (string) $base[$id]['reason'];
                $base[$id]['source'] = 'AI';
            }
        } catch (\Throwable $e) {
            $this->lastAiError = 'Erreur OpenAI (stock forecast): '.$e->getMessage();
            return $base;
        }

        return $base;
    }

    private function buildV1Reason(int $stock, int $sold30d, ?float $daysLeft): string
    {
        if ($stock <= 0) {
            return 'Stock epuise: reapprovisionnement urgent.';
        }
        if ($daysLeft !== null && $daysLeft <= 3.0) {
            return 'Risque eleve de rupture sous 3 jours.';
        }
        if ($daysLeft !== null && $daysLeft <= 7.0) {
            return 'Stock faible au rythme de vente actuel.';
        }
        if ($sold30d === 0) {
            return 'Aucune vente recente: stock stable.';
        }

        return 'Prevision stable selon les ventes des 30 derniers jours.';
    }

    private function isAiEnabled(): bool
    {
        $value = strtolower($this->readEnv('AI_STOCK_ENABLED', '0'));

        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    public function getLastAiError(): string
    {
        return $this->lastAiError;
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

