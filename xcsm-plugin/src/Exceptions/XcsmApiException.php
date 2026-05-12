<?php
declare(strict_types=1);
namespace Xcsm\EnricherPlugin\Exceptions;

/** Levee quand l'API XCSM repond avec une erreur HTTP (4xx, 5xx). */
class XcsmApiException extends \RuntimeException {}
