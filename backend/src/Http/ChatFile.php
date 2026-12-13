<?php

declare(strict_types=1);

namespace App\Http;

use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * The uploaded chat export. Its size is limited by PHP, so PHP has already dropped a larger one.
 */
final class ChatFile
{
    public static function of(Request $request): UploadedFile
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            // When the whole request is too large, PHP gives no files at all.
            throw (int) $request->headers->get('Content-Length') > UploadedFile::getMaxFilesize()
                ? self::tooLarge()
                : new RuleViolation(RuleCode::InvalidFile, 'Виберіть файл з експортом чату.');
        }
        if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            throw self::tooLarge();
        }
        if (!$file->isValid()) {
            throw new RuleViolation(RuleCode::InvalidFile, 'Файл не вдалося завантажити. Спробуйте ще раз.');
        }

        return $file;
    }

    private static function tooLarge(): RuleViolation
    {
        return new RuleViolation(RuleCode::InvalidFile, \sprintf('Файл завеликий: можна не більше %d МБ.', intdiv((int) UploadedFile::getMaxFilesize(), 1024 * 1024)));
    }
}
