<?php

namespace App\Controller;

use App\Dto\ReportQuery;
use App\Entity\User;
use App\Http\MapInput;
use App\Security\CurrentUser;
use App\Service\MonthlyReport;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class ReportController
{
    #[Route('/reports/{month}', methods: ['GET'])]
    public function __invoke(
        #[CurrentUser] User $user,
        #[MapInput(fromQuery: true, routeParameters: ['month'])] ReportQuery $query,
        MonthlyReport $report,
    ): JsonResponse {
        return new JsonResponse($report->build($user, $query->month));
    }
}
