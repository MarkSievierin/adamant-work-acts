<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\ConfirmProposal;
use App\Application\Volume\RejectProposal;
use App\Http\Id;
use App\Http\Request\AcceptExtraRequest;
use App\Http\Request\ConfirmRequest;
use App\Http\Request\EmptyRequest;
use App\Number\Decimal;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/proposals/{id}', requirements: ['id' => Id::PATTERN], methods: ['POST'])]
final readonly class ProposalController
{
    #[Route('/confirm')]
    public function confirm(int $id, ConfirmProposal $confirmProposal, #[MapRequestPayload('json')] ConfirmRequest $request = new ConfirmRequest()): Response
    {
        $confirmProposal(
            $id,
            $request->lineId,
            Decimal::parseOptional($request->qty, Decimal::QTY_SCALE),
            Decimal::parseOptional($request->acknowledgedExcess, Decimal::QTY_SCALE),
            $request->separateWork,
        );

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/accept-extra')]
    public function acceptExtra(int $id, AcceptExtraWork $acceptExtraWork, #[MapRequestPayload('json')] AcceptExtraRequest $request = new AcceptExtraRequest()): JsonResponse
    {
        $extraWorkId = $acceptExtraWork($id, $request->description, $request->unit, Decimal::parseOptional($request->qty, Decimal::QTY_SCALE), $request->note);

        return new JsonResponse(['id' => $extraWorkId], Response::HTTP_CREATED);
    }

    #[Route('/agree-duplicate')]
    public function agreeWithDuplicate(int $id, AgreeWithDuplicate $agreeWithDuplicate, #[MapRequestPayload('json')] EmptyRequest $request = new EmptyRequest()): Response
    {
        $agreeWithDuplicate($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/reject')]
    public function reject(int $id, RejectProposal $rejectProposal, #[MapRequestPayload('json')] EmptyRequest $request = new EmptyRequest()): Response
    {
        $rejectProposal($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
