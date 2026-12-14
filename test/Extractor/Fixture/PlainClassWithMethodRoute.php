<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

final class PlainClassWithMethodRoute
{
    // @phpstan-ignore attribute.target (2.0 rejects route attributes on methods; this fixture proves it)
    #[Get('/plain')]
    public function list(): string
    {
        return 'plain';
    }
}
