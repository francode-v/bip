<?php

declare(strict_types=1);

namespace BipSimple;

use RuntimeException;

final class ValidationException extends RuntimeException {}

final class NotFoundException extends RuntimeException {}

final class ConfigException extends RuntimeException {}

final class StoreException extends RuntimeException {}
