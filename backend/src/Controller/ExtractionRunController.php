<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Extraction\RunExtraction;
use App\Http\Id;
use App\Http\Request\EmptyRequest;
use App\Repository\EstimateRepository;
use App\View\ExtractionRunsView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ExtractionRunController
{
    /** More than the limit of the request to the model, see LanguageModelFactory. */
    private const int TIME_LIMIT_SECONDS = 360;

    #[Route('/extraction-runs', methods: ['POST'])]
    public function start(EstimateRepository $estimates, RunExtraction $runExtraction, #[MapRequestPayload('json')] EmptyRequest $request = new EmptyRequest()): JsonResponse
    {
        set_time_limit(self::TIME_LIMIT_SECONDS);
        // The answer of the model is paid, so it is saved even when the engineer closes the page.
        ignore_user_abort(true);

        return new JsonResponse(['id' => $runExtraction($estimates->onlyId())?->runId]);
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
