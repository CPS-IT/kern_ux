<?php

declare(strict_types=1);

namespace CPSIT\KernUx\Asset;

final readonly class InstallResult
{
    public function __construct(
        public string $version,
        public string $targetPath,
        public int $fileCount,
        public bool $skipped = false,
    ) {}
}
