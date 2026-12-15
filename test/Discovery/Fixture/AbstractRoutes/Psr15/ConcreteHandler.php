<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Discovery\Fixture\AbstractRoutes\Psr15;

use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

// Class attributes are not inherited, so the concrete handler declares its own route.
#[Get('/inherited')]
final class ConcreteHandler extends AbstractHandler {}
