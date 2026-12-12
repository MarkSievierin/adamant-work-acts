<?php

declare(strict_types=1);

namespace App\Rule;

enum RuleCode: string
{
    case NotFound = 'not_found';
    case AlreadyDecided = 'already_decided';
    case AlreadyRevoked = 'already_revoked';
    case Incomplete = 'incomplete';
    case InvalidQuantity = 'invalid_quantity';
    case OverEstimate = 'over_estimate';
    case BelowActs = 'below_acts';
    case OriginalPending = 'original_pending';
    case CorrectionOfCorrection = 'correction_of_correction';
    case OtherDecisionConfirmed = 'other_decision_confirmed';
    case OriginalRejected = 'original_rejected';
    case NothingToCorrect = 'nothing_to_correct';
    case AlreadyCounted = 'already_counted';
    case DuplicateClosed = 'duplicate_closed';
    case NotDuplicate = 'not_duplicate';
    case ExtraWorkAccepted = 'extra_work_accepted';
}
