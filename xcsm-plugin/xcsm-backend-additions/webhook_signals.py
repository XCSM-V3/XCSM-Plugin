"""
webhook_signals.py
Signaux Django — Declenchement automatique des webhooks XCSM.

Ce module connecte les signaux Django ORM sur les modeles Cours
pour envoyer automatiquement des webhooks vers Moodle-Client
lors de changements d'etat (publication, modification, suppression).

Installation :
    Dans xcsm/apps.py :

        class XcsmConfig(AppConfig):
            name = 'xcsm'

            def ready(self):
                import xcsm.services.webhook_signals  # Connexion des signaux

Logique de declenchement :
    - pre_save  : sauvegarde l'etat 'est_publie' avant modification
    - post_save : compare avant/apres pour detecter un changement de statut
      * non_publie -> publie  => evenement "publish"
      * publie    -> publie   => evenement "update" (modification du contenu)
    - post_delete               => evenement "delete"
"""

import logging
from django.db.models.signals import post_delete, post_save, pre_save
from django.dispatch import receiver

# Import du modele Cours — adapter le chemin si besoin
from xcsm.models import Cours  # noqa: E402

from .webhook_sender import webhook_sender

logger = logging.getLogger("xcsm.signals")


# =============================================================================
# pre_save : memoriser l'etat avant modification
# =============================================================================

@receiver(pre_save, sender=Cours)
def cours_pre_save(sender, instance, **kwargs):
    """
    Memorise l'etat de publication avant la sauvegarde pour detecter
    le passage non_publie -> publie dans post_save.
    """
    if instance.pk:
        try:
            ancien = sender.objects.get(pk=instance.pk)
            instance._ancien_est_publie = ancien.est_publie
        except sender.DoesNotExist:
            instance._ancien_est_publie = False
    else:
        # Nouvelle instance : pas d'etat precedent
        instance._ancien_est_publie = False


# =============================================================================
# post_save : detection des changements et emission des webhooks
# =============================================================================

@receiver(post_save, sender=Cours)
def cours_post_save(sender, instance, created, **kwargs):
    """
    Detecte les changements de statut d'un cours et emet le webhook approprie.

    Cas couverts :
    1. Cours cree ET publie d'emblee       -> "publish"
    2. Cours mis a jour et vient d'etre publie -> "publish"
    3. Cours deja publie et modifie        -> "update"
    4. Cours non publie (brouillon)        -> pas de webhook
    """
    est_publie = getattr(instance, "est_publie", False)

    if not est_publie:
        logger.debug(
            "[Signal] Cours '%s' non publie — pas de webhook.", instance.id
        )
        return

    # Extraction du moodle_course_id si present sur le modele
    moodle_course_id = getattr(instance, "moodle_course_id", None)
    if moodle_course_id:
        try:
            moodle_course_id = int(moodle_course_id)
        except (TypeError, ValueError):
            moodle_course_id = None

    ancien_est_publie = getattr(instance, "_ancien_est_publie", False)

    if created or not ancien_est_publie:
        # Premiere publication
        logger.info("[Signal] Cours '%s' publie -> webhook 'publish'", instance.id)
        webhook_sender.send(
            "publish",
            cours_id        = str(instance.id),
            moodle_course_id= moodle_course_id,
        )
    else:
        # Modification d'un cours deja publie
        logger.info("[Signal] Cours '%s' modifie -> webhook 'update'", instance.id)
        webhook_sender.send(
            "update",
            cours_id        = str(instance.id),
            moodle_course_id= moodle_course_id,
        )


# =============================================================================
# post_delete : cours supprime
# =============================================================================

@receiver(post_delete, sender=Cours)
def cours_post_delete(sender, instance, **kwargs):
    """
    Emet un webhook 'delete' quand un cours est supprime de Django XCSM.
    """
    est_publie = getattr(instance, "est_publie", False)
    if not est_publie:
        return  # Un cours non publie n'a pas de copie chez Moodle-Client

    moodle_course_id = getattr(instance, "moodle_course_id", None)

    logger.info("[Signal] Cours '%s' supprime -> webhook 'delete'", instance.id)
    webhook_sender.send(
        "delete",
        cours_id        = str(instance.id),
        moodle_course_id= int(moodle_course_id) if moodle_course_id else None,
    )
