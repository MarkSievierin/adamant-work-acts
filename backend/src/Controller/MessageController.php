<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Extraction\CloseWithoutWork;
use App\Application\Volume\AddProposal;
use App\Http\Id;
use App\Http\Request\AddProposalRequest;
use App\Http\Request\EmptyRequest;
use App\Number\Decimal;
use App\Repository\EstimateRepository;
use App\View\MessagesView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class MessageController
{
    #[Route('/messages', methods: ['GET'])]
    public function list(EstimateRepository $estimates, MessagesView $view): JsonResponse
    {
        return new JsonResponse($view->list($estimates->onlyId()));
    }

    #[Route('/messages/{id}/proposals', requirements: ['id' => Id::PATTERN], methods: ['POST'])]
    public function addProposal(int $id, #[MapRequestPayload('json')] AddProposalRequest $request, AddProposal $addProposal): JsonResponse
    {
        $proposalId = $addProposal($id, $request->lineId, Decimal::parse($request->qty, Decimal::QTY_SCALE), $request->unit, $request->description);

        return new JsonResponse(['id' => $proposalId], Response::HTTP_CREATED);
    }

    #[Route('/messages/{id}/no-work', requirements: ['id' => Id::PATTERN], methods: ['POST'])]
    public function closeWithoutWork(int $id, CloseWithoutWork $closeWithoutWork, #[MapRequestPayload('json')] EmptyRequest $request = new EmptyRequest()): Response
    {
        $closeWithoutWork($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
