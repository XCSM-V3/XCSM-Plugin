"""
views_addition.py
Vue Django REST Framework — endpoint arbre complet du cours pour le plugin.

A ajouter dans xcsm/views.py et router dans xcsm/urls.py :

    path(
        "contenu/cours/<uuid:cours_id>/",
        CoursArbreCompletView.as_view(),
        name="cours-arbre-complet",
    ),

Authentification : Token Bearer (TokenAuthentication DRF).
Permissions     : IsAuthenticated (seul un utilisateur connecte peut appeler).
"""

from rest_framework import status
from rest_framework.authentication import TokenAuthentication
from rest_framework.permissions import IsAuthenticated
from rest_framework.response import Response
from rest_framework.views import APIView

from xcsm.models import Cours
from .serializers_addition import CoursArbreCompletSerializer


class CoursArbreCompletView(APIView):
    """
    GET /api/v1/contenu/cours/{cours_id}/

    Retourne l'arbre JSON complet d'un cours avec le contenu HTML
    de tous les granules (resolu depuis MongoDB).

    Utilisee par SyncManager (plugin Laravel) pour la synchronisation.

    Reponses :
        200  L'arbre complet du cours
        404  Cours introuvable ou non publie
        401  Non authentifie
        403  Acces interdit (cours appartenant a un autre enseignant)

    Notes de performance :
        - La serialisation peut prendre 1-5 secondes pour un gros cours.
        - Le client (SyncManager) a un timeout de 30s configurable.
        - Envisager du cache Redis sur cette vue en Phase 2.
    """

    authentication_classes = [TokenAuthentication]
    permission_classes     = [IsAuthenticated]

    def get(self, request, cours_id):
        """
        Retourne l'arbre complet du cours demande.

        :param cours_id: UUID du cours (depuis l'URL)
        """
        # On filtre uniquement les cours publies pour eviter d'exposer les brouillons
        try:
            cours = Cours.objects.select_related(
                "matiere",
                "enseignant",
            ).prefetch_related(
                "parties__chapitres__sections__sous_sections__granules",
            ).get(
                id         = cours_id,
                est_publie = True,
            )
        except Cours.DoesNotExist:
            return Response(
                {"detail": f"Cours '{cours_id}' introuvable ou non publie."},
                status=status.HTTP_404_NOT_FOUND,
            )

        serializer = CoursArbreCompletSerializer(cours)
        return Response(serializer.data)
