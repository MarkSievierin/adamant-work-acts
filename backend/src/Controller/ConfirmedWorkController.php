<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Volume\ChangeConfirmedWork;
use App\Http\Id;
use App\Http\Request\ConfirmRequest;
use App\Number\Decimal;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ConfirmedWorkController
{
    #[Route('/confirmed-works/{id}', requirements: ['id' => Id::PATTERN], methods: ['PATCH'])]
    public function __invoke(int $id, #[MapRequestPayload('json')] ConfirmRequest $request, ChangeConfirmedWork $changeConfirmedWork): Response
    {
        $changeConfirmedWork(
            $id,
            $request->lineId,
            Decimal::parseOptional($request->qty, Decimal::QTY_SCALE),
            Decimal::parseOptional($request->acknowledgedExcess, Decimal::QTY_SCALE),
            $request->separateWork,
        );

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
