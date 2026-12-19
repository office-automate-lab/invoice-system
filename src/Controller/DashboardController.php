<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Repository\DashboardRepository;
use App\Repository\DocumentRepository;

final class DashboardController extends Controller
{
    public function index(Request $req): Response
    {
        $today = new \DateTimeImmutable($this->today());
        $monthStart = $today->modify('first day of this month');
        $from = $monthStart->modify('-11 months');
        $repo = new DashboardRepository($this->pdo);

        return $this->view('dashboard', [
            'title' => 'ダッシュボード',
            'month' => $monthStart,
            'kpis' => $repo->kpis($this->orgId(), $monthStart->format('Y-m-d'), $today->modify('last day of this month')->format('Y-m-d'), $today->format('Y-m-d')),
            'monthly' => $repo->monthly($this->orgId(), $from->format('Y-m-d'), 12),
            'ranking' => $repo->clientRanking($this->orgId(), $from->format('Y-m-d')),
            'rankingFrom' => $from,
            'dueSoon' => $repo->dueSoon($this->orgId(), $today->modify('+7 days')->format('Y-m-d')),
            'recent' => (new DocumentRepository($this->pdo))->search($this->orgId(), [], $today->format('Y-m-d'), 1, 6),
            'today' => $today->format('Y-m-d'),
        ]);
    }
}
