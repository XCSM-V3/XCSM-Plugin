<?php
declare(strict_types=1);
namespace Xcsm\EnricherPlugin\Exceptions;

/** Levee quand le serveur XCSM est injoignable (ConnectException). */
class XcsmOfflineException extends \RuntimeException {}
