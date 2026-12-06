<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A PDF to import (`RuleResource::import()`) with its name, which labels its rule while it is extracted */
final readonly class RuleImportFile
{
    public function __construct(
        /** A non-empty string of at most 150 characters, unique in the import */
        public string $name,
        /** The PDF in base64, or a `data:` URI */
        public string $content,
    ) {
    }
}
