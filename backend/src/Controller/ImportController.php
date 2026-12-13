<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Chat\ImportChat;
use App\Http\ChatFile;
use App\Repository\EstimateRepository;
use App\View\ImportResultView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ImportController
{
    #[Route('/imports', methods: ['POST'])]
    public function __invoke(Request $request, EstimateRepository $estimates, ImportChat $importChat): JsonResponse
    {
        $file = ChatFile::of($request);

        return new JsonResponse(ImportResultView::show($importChat($estimates->onlyId(), $file->getClientOriginalName(), $file->getContent())));
    }
}
