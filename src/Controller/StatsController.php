<?php

namespace App\Controller;

use App\Repository\CommandeRepository;
use App\Repository\ProduitRepository;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StatsController extends AbstractController
{
    #[Route('/stats/produits', name: 'app_stats_produits', methods: ['GET'])]
    public function produits(ProduitRepository $produitRepository, ChartBuilderInterface $chartBuilder): Response
    {
        $byType = $produitRepository->countByType();
        $byCategorie = $produitRepository->countByCategorie();

        $typeChart = $chartBuilder->createChart(Chart::TYPE_BAR);
        $typeChart->setData([
            'labels' => array_map(static fn(array $row): string => (string) ($row['type'] ?? ''), $byType),
            'datasets' => [[
                'label' => 'Nombre de produits',
                'backgroundColor' => ['#1d4ed8', '#0ea5e9', '#14b8a6', '#22c55e'],
                'borderColor' => '#0f172a',
                'borderWidth' => 0,
                'borderRadius' => 12,
                'barPercentage' => 0.62,
                'categoryPercentage' => 0.7,
                'maxBarThickness' => 48,
                'data' => array_map(static fn(array $row): int => (int) ($row['count'] ?? 0), $byType),
            ]],
        ]);
        $typeChart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => ['display' => false],
                'tooltip' => [
                    'backgroundColor' => '#0f172a',
                    'titleColor' => '#ffffff',
                    'bodyColor' => '#e2e8f0',
                    'padding' => 10,
                    'displayColors' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'grid' => ['display' => false],
                    'ticks' => ['color' => '#334155', 'font' => ['size' => 12, 'weight' => '600']],
                ],
                'y' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => '#e2e8f0'],
                    'ticks' => ['stepSize' => 1, 'color' => '#64748b'],
                ],
            ],
        ]);

        $categorieChart = $chartBuilder->createChart(Chart::TYPE_BAR);
        $categorieChart->setData([
            'labels' => array_map(static fn(array $row): string => (string) ($row['categorie'] ?? ''), $byCategorie),
            'datasets' => [[
                'label' => 'Nombre de produits',
                'backgroundColor' => '#0f766e',
                'borderColor' => '#134e4a',
                'borderWidth' => 0,
                'borderRadius' => 10,
                'barPercentage' => 0.58,
                'categoryPercentage' => 0.75,
                'maxBarThickness' => 44,
                'data' => array_map(static fn(array $row): int => (int) ($row['count'] ?? 0), $byCategorie),
            ]],
        ]);
        $categorieChart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => ['display' => false],
                'tooltip' => [
                    'backgroundColor' => '#022c22',
                    'titleColor' => '#ffffff',
                    'bodyColor' => '#d1fae5',
                    'padding' => 10,
                    'displayColors' => false,
                ],
            ],
            'indexAxis' => 'y',
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => '#e2e8f0'],
                    'ticks' => ['stepSize' => 1, 'color' => '#64748b'],
                ],
                'y' => [
                    'grid' => ['display' => false],
                    'ticks' => ['color' => '#334155', 'font' => ['size' => 12, 'weight' => '600']],
                ],
            ],
        ]);

        return $this->render('stats/produits.html.twig', [
            'top_cheapest' => $produitRepository->findTopCheapest(5),
            'top_expensive' => $produitRepository->findTopExpensive(5),
            'total_count' => $produitRepository->countAll(),
            'avg_price' => $produitRepository->averagePrice(),
            'by_type' => $byType,
            'by_categorie' => $byCategorie,
            'type_chart' => $typeChart,
            'categorie_chart' => $categorieChart,
        ]);
    }

    #[Route('/stats/commandes', name: 'app_stats_commandes', methods: ['GET'])]
    public function commandes(CommandeRepository $commandeRepository, ChartBuilderInterface $chartBuilder): Response
    {
        $since = (new \DateTimeImmutable('first day of -5 month'))->setTime(0, 0, 0);
        $orders = $commandeRepository->findSince($since);
        $monthly = [];

        for ($i = 0; $i < 6; ++$i) {
            $month = (new \DateTimeImmutable('first day of -'.(5 - $i).' month'))->setTime(0, 0, 0);
            $key = $month->format('Y-m');
            $monthly[$key] = [
                'label' => $month->format('M Y'),
                'count' => 0,
                'revenue' => 0.0,
            ];
        }

        foreach ($orders as $order) {
            $date = $order->getDateCommande();
            if (!$date instanceof \DateTimeInterface) {
                continue;
            }

            $key = $date->format('Y-m');
            if (!isset($monthly[$key])) {
                continue;
            }

            $monthly[$key]['count']++;
            $monthly[$key]['revenue'] += (float) ($order->getTotal() ?? 0);
        }

        $monthlyLabels = array_map(static fn(array $m): string => $m['label'], array_values($monthly));
        $monthlyCounts = array_map(static fn(array $m): int => (int) $m['count'], array_values($monthly));
        $monthlyRevenue = array_map(static fn(array $m): float => round((float) $m['revenue'], 2), array_values($monthly));

        $topProducts = $commandeRepository->findTopOrderedProducts(8);
        $topProductLabels = array_map(static fn(array $p): string => (string) $p['nom'], $topProducts);
        $topProductQty = array_map(static fn(array $p): int => (int) $p['qty'], $topProducts);

        $monthlyChart = $chartBuilder->createChart(Chart::TYPE_LINE);
        $monthlyChart->setData([
            'labels' => $monthlyLabels,
            'datasets' => [
                [
                    'label' => 'Commandes',
                    'data' => $monthlyCounts,
                    'borderColor' => '#2563eb',
                    'backgroundColor' => 'rgba(37, 99, 235, 0.12)',
                    'pointBackgroundColor' => '#1d4ed8',
                    'fill' => true,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Revenu (DT)',
                    'data' => $monthlyRevenue,
                    'borderColor' => '#059669',
                    'backgroundColor' => 'rgba(5, 150, 105, 0.08)',
                    'pointBackgroundColor' => '#047857',
                    'fill' => false,
                    'tension' => 0.35,
                    'yAxisID' => 'y1',
                ],
            ],
        ]);
        $monthlyChart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => ['position' => 'bottom'],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['stepSize' => 1, 'color' => '#475569'],
                    'grid' => ['color' => '#e2e8f0'],
                ],
                'y1' => [
                    'beginAtZero' => true,
                    'position' => 'right',
                    'ticks' => ['color' => '#065f46'],
                    'grid' => ['drawOnChartArea' => false],
                ],
                'x' => [
                    'ticks' => ['color' => '#334155'],
                    'grid' => ['display' => false],
                ],
            ],
        ]);

        $topProductsChart = $chartBuilder->createChart(Chart::TYPE_BAR);
        $topProductsChart->setData([
            'labels' => $topProductLabels,
            'datasets' => [[
                'label' => 'Quantite commandee',
                'data' => $topProductQty,
                'backgroundColor' => '#0ea5e9',
                'borderRadius' => 10,
                'maxBarThickness' => 42,
            ]],
        ]);
        $topProductsChart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => ['stepSize' => 1, 'color' => '#475569'],
                    'grid' => ['color' => '#e2e8f0'],
                ],
                'y' => [
                    'ticks' => ['color' => '#334155'],
                    'grid' => ['display' => false],
                ],
            ],
        ]);

        $totalOrders = $commandeRepository->countAll();
        $totalRevenue = $commandeRepository->sumRevenue();

        return $this->render('stats/commandes.html.twig', [
            'total_orders' => $totalOrders,
            'total_revenue' => $totalRevenue,
            'avg_basket' => $totalOrders > 0 ? ($totalRevenue / $totalOrders) : 0.0,
            'monthly_chart' => $monthlyChart,
            'top_products_chart' => $topProductsChart,
            'top_products' => $topProducts,
        ]);
    }
}
