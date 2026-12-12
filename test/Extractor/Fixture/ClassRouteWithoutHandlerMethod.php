<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/without-handler-method')]
#[MiddlewareModifierB(['class.mw'])]
final class ClassRouteWithoutHandlerMethod {}
