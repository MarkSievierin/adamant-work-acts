<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Extraction\QueueExtraction;
use App\Http\Id;
use App\Http\Request\EmptyRequest;
use App\Repository\EstimateRepository;
use App\View\ExtractionRunsView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ExtractionRunController
{
    #[Route('/extraction-runs', methods: ['POST'])]
    public function start(EstimateRepository $estimates, QueueExtraction $queueExtraction, #[MapRequestPayload('json')] EmptyRequest $request = new EmptyRequest()): JsonResponse
    {
        $id = $queueExtraction($estimates->onlyId());

        return new JsonResponse(['id' => $id], null === $id ? Response::HTTP_OK : Response::HTTP_ACCEPTED);
    }

    #[Route('/extraction-runs', methods: ['GET'])]
    public function list(EstimateRepository $estimates, ExtractionRunsView $view): JsonResponse
    {
        return new JsonResponse($view->list($estimates->onlyId()));
    }

    #[Route('/extraction-runs/{id}', requirements: ['id' => Id::PATTERN], methods: ['GET'])]
    public function show(int $id, ExtractionRunsView $view): JsonResponse
    {
        return new JsonResponse($view->show($id));
    }
}
