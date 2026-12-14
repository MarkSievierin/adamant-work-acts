<?php

declare(strict_types=1);

namespace App\Rule;

enum RuleCode: string
{
    case NotFound = 'not_found';
    case InvalidFile = 'invalid_file';
    case AlreadyDecided = 'already_decided';
    case AlreadyRevoked = 'already_revoked';
    case AlreadyProcessed = 'already_processed';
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
    case ForwardCounted = 'forward_counted';
    case LineCounted = 'line_counted';
    case DuplicateClosed = 'duplicate_closed';
    case NotDuplicate = 'not_duplicate';
    case ExtraWorkAccepted = 'extra_work_accepted';
    case ExtractionActive = 'extraction_active';
    case InvalidPrice = 'invalid_price';
    case InvalidPeriod = 'invalid_period';
    case EmptyAct = 'empty_act';
    case RepeatedLine = 'repeated_line';
    case TotalTooLarge = 'total_too_large';
    case OverAvailable = 'over_available';
    case StatusNotAllowed = 'status_not_allowed';

    /**
     * Without a default on purpose: a new code must choose its group.
     */
    public function group(): RuleGroup
    {
        return match ($this) {
            self::NotFound => RuleGroup::NotFound,
            self::InvalidFile,
            self::Incomplete,
            self::InvalidQuantity,
            self::InvalidPrice,
            self::InvalidPeriod,
            self::EmptyAct,
            self::RepeatedLine,
            self::TotalTooLarge => RuleGroup::InvalidInput,
            self::AlreadyDecided,
            self::AlreadyRevoked,
            self::AlreadyProcessed,
            self::OverEstimate,
            self::BelowActs,
            self::OriginalPending,
            self::CorrectionOfCorrection,
            self::OtherDecisionConfirmed,
            self::OriginalRejected,
            self::NothingToCorrect,
            self::AlreadyCounted,
            self::ForwardCounted,
            self::LineCounted,
            self::DuplicateClosed,
            self::NotDuplicate,
            self::ExtraWorkAccepted,
            self::ExtractionActive,
            self::OverAvailable,
            self::StatusNotAllowed => RuleGroup::NotAllowedNow,
        };
    }
}
