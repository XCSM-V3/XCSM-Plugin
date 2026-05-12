"""
webhook_sender.py
Service Django XCSM — Emission des webhooks HMAC vers Moodle-Client.

Ce module est appele depuis les signaux Django (post_save, post_delete)
des modeles Cours pour notifier Moodle-Client en temps reel.

Installation dans XCSM Django :
    1. Copier ce fichier dans xcsm/services/webhook_sender.py
    2. Ajouter XCSM_WEBHOOK_SECRET et XCSM_MOODLE_WEBHOOK_URL dans settings.py
    3. Connecter les signaux dans xcsm/apps.py (voir webhook_signals.py)

Variables d'environnement requises (.env Django) :
    XCSM_WEBHOOK_SECRET      Secret HMAC partage avec Moodle-Client (min. 32 chars)
    XCSM_MOODLE_WEBHOOK_URL  URL de base de Moodle-Client (ex: http://moodle-client.local)

Protocole de signature (identique a WebhookVerifier.php) :
    signed_string = str(timestamp) + "." + json_body
    signature     = HMAC-SHA256(key=SECRET, msg=signed_string)
    header        = "t=" + timestamp + ",v1=" + hex(signature)
"""

import hashlib
import hmac
import json
import logging
import time
from typing import Any, Dict, Literal, Optional

import requests
from django.conf import settings

logger = logging.getLogger("xcsm.webhook")

# Evenements supportes
WebhookEvent = Literal["publish", "update", "delete"]

# Timeout HTTP pour l'envoi de webhook (en secondes)
WEBHOOK_TIMEOUT = 10


class WebhookSender:
    """
    Envoie des webhooks signes HMAC-SHA256 vers Moodle-Client.

    Usage :
        sender = WebhookSender()
        sender.send("publish", cours_id="uuid-du-cours", moodle_course_id=42)
        sender.send("delete",  cours_id="uuid-du-cours")
    """

    def __init__(self) -> None:
        self.secret: str = getattr(settings, "XCSM_WEBHOOK_SECRET", "")
        self.base_url: str = getattr(settings, "XCSM_MOODLE_WEBHOOK_URL", "").rstrip("/")

        if not self.secret:
            logger.warning(
                "[WebhookSender] XCSM_WEBHOOK_SECRET non configure. "
                "Les webhooks ne seront pas envoyes."
            )
        if not self.base_url:
            logger.warning(
                "[WebhookSender] XCSM_MOODLE_WEBHOOK_URL non configure. "
                "Les webhooks ne seront pas envoyes."
            )

    # =========================================================================
    # API publique
    # =========================================================================

    def send(
        self,
        event: WebhookEvent,
        cours_id: str,
        moodle_course_id: Optional[int] = None,
        extra: Optional[Dict[str, Any]] = None,
    ) -> bool:
        """
        Envoie un webhook pour l'evenement donne.

        :param event:            "publish" | "update" | "delete"
        :param cours_id:         UUID du cours XCSM
        :param moodle_course_id: ID du cours dans Moodle-Client (optionnel)
        :param extra:            Donnees supplementaires a inclure dans le payload
        :returns:                True si envoye avec succes, False sinon
        """
        if not self.secret or not self.base_url:
            logger.debug(
                "[WebhookSender] Configuration incomplète, webhook '%s' ignore.", event
            )
            return False

        endpoint = f"{self.base_url}/xcsm/webhook/{event}"
        payload  = {
            "cours_id"        : cours_id,
            "moodle_course_id": moodle_course_id,
            "event_type"      : event,
            "timestamp"       : int(time.time()),
        }
        if extra:
            payload.update(extra)

        json_body = json.dumps(payload, separators=(",", ":"), ensure_ascii=False)
        headers   = self._build_headers(json_body)

        try:
            logger.info(
                "[WebhookSender] Envoi webhook '%s' pour cours='%s' vers %s",
                event, cours_id, endpoint,
            )
            response = requests.post(
                url     = endpoint,
                data    = json_body.encode("utf-8"),
                headers = headers,
                timeout = WEBHOOK_TIMEOUT,
            )
            response.raise_for_status()

            logger.info(
                "[WebhookSender] Webhook '%s' accepte : HTTP %d",
                event, response.status_code,
            )
            return True

        except requests.exceptions.ConnectionError as exc:
            logger.error(
                "[WebhookSender] Moodle-Client injoignable (%s) : %s",
                endpoint, exc,
            )
        except requests.exceptions.Timeout:
            logger.error(
                "[WebhookSender] Timeout apres %ds sur webhook '%s'",
                WEBHOOK_TIMEOUT, event,
            )
        except requests.exceptions.HTTPError as exc:
            logger.error(
                "[WebhookSender] Reponse HTTP %d sur webhook '%s' : %s",
                exc.response.status_code, event, exc.response.text,
            )

        return False

    # =========================================================================
    # Methodes privees
    # =========================================================================

    def _build_headers(self, json_body: str) -> Dict[str, str]:
        """
        Construit les headers HTTP dont la signature HMAC-SHA256.

        Format du header X-XCSM-Signature :
            t={timestamp},v1={hex_signature}
        """
        timestamp   = str(int(time.time()))
        to_sign     = f"{timestamp}.{json_body}"
        signature   = hmac.new(
            key      = self.secret.encode("utf-8"),
            msg      = to_sign.encode("utf-8"),
            digestmod= hashlib.sha256,
        ).hexdigest()

        return {
            "Content-Type"      : "application/json; charset=utf-8",
            "X-XCSM-Signature"  : f"t={timestamp},v1={signature}",
            "User-Agent"        : "XCSM-Django-Webhook/1.0",
        }


# Instance singleton pour une utilisation directe
webhook_sender = WebhookSender()
