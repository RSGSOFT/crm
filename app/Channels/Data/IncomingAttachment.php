<?php

declare(strict_types=1);

namespace App\Channels\Data;

final readonly class IncomingAttachment
{
    public const string TYPE_IMAGE = 'image';

    public const string TYPE_VOICE = 'voice';

    public const string TYPE_DOCUMENT = 'document';

    /**
     * @param  string  $fileId  the channel's id, used to download the file later
     * @param  string|null  $uniqueId  stable id of the same file across bots, when the channel has one
     * @param  int|null  $duration  length of a recording in seconds
     * @param  string|null  $name  file name of a document
     * @param  string|null  $mime  media type of a document
     */
    public function __construct(
        public string $type,
        public string $fileId,
        public ?string $uniqueId = null,
        public ?int $size = null,
        public ?int $duration = null,
        public ?string $name = null,
        public ?string $mime = null,
    ) {}
}
