<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/inherited-handle')]
final class InheritedHandleClassRouteHandler extends HandleModifierBase {}
