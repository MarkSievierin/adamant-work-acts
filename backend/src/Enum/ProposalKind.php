<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * None is an explicit "no finished work here", so it differs from a message the model skipped.
 */
enum ProposalKind: string
{
    case Work = 'work';
    case Extra = 'extra';
    case Question = 'question';
    case Duplicate = 'duplicate';
    case Correction = 'correction';
    case None = 'none';
}
