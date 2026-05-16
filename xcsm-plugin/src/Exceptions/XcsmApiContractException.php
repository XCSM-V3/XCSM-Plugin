<?php
declare(strict_types=1);
namespace Xcsm\EnricherPlugin\Exceptions;

/**
 * Levée quand la réponse de l'API Django XCSM ne respecte pas
 * le contrat de champs attendu par le plugin (champ manquant ou renommé).
 */
class XcsmApiContractException extends \RuntimeException {}
