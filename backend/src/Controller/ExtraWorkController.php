<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Volume\EditExtraWorkNote;
use App\Http\Id;
use App\Http\Request\EditNoteRequest;
use App\Repository\EstimateRepository;
use App\View\ExtraWorksView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

final readonly class ExtraWorkController
{
    #[Route('/extra-works', methods: ['GET'])]
    public function list(EstimateRepository $estimates, ExtraWorksView $view): JsonResponse
    {
        return new JsonResponse($view->list($estimates->onlyId()));
    }

    #[Route('/extra-works/{id}', requirements: ['id' => Id::PATTERN], methods: ['PATCH'])]
    public function editNote(
        int $id,
        // Otherwise a nullable field that is missing would be null: the note would be deleted.
        #[MapRequestPayload('json', [AbstractNormalizer::REQUIRE_ALL_PROPERTIES => true])] EditNoteRequest $request,
        EditExtraWorkNote $editExtraWorkNote,
    ): Response {
        $editExtraWorkNote($id, $request->note);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
