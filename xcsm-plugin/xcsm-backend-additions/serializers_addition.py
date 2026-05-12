"""
serializers_addition.py
Serialiseurs Django REST Framework supplementaires pour l'API XCSM Plugin.

Ces serialiseurs definissent l'endpoint
GET /api/v1/contenu/cours/{cours_id}/

qui retourne l'arbre COMPLET du cours :
    Cours
      parties[]
        chapitres[]
          sections[]
            sous_sections[]
              granules[]
                contenu_html (resolu depuis MongoDB)

Le contenu des granules (stocke en MongoDB) est joint ici cote Django.
La jointure MongoDB -> Django est synchrone pour cet endpoint.

A ajouter dans xcsm/serializers.py (ou importer dans ce fichier).
"""

from rest_framework import serializers
from xcsm.models import (
    Cours, Partie, Chapitre, Section, SousSection, Granule
)


# =============================================================================
# Serialiseurs pour l'arbre complet (lecture seule, used by plugin)
# =============================================================================

class GranulePluginSerializer(serializers.ModelSerializer):
    """
    Serialiseur d'un granule avec resolution du contenu HTML depuis MongoDB.

    Le champ contenu_html est calcule en appelant la methode
    get_contenu_html() qui fait la jointure MongoDB.
    """

    # Champ calcule : appel MongoDB pour recuperer le HTML transforme
    contenu_html = serializers.SerializerMethodField()

    class Meta:
        model  = Granule
        fields = [
            "id",
            "titre",
            "type_contenu",
            "mongo_contenu_id",
            "source_pdf_page",
            "ordre",
            "contenu_html",
        ]

    def get_contenu_html(self, granule) -> str:
        """
        Recupere le contenu HTML transforme depuis MongoDB.

        Strategie :
          1. Cherche le document MongoDB par granule.mongo_contenu_id
          2. Retourne le champ contenu_html du document MongoDB
          3. Si introuvable : retourne une balise <p> avec le titre
             (fallback gracieux, jamais de crash)

        IMPORTANT : s'assurer que la collection MongoDB est indexee
        sur _id pour que cette requete soit O(1).
        """
        if not granule.mongo_contenu_id:
            return f"<p>{granule.titre}</p>"

        try:
            from xcsm.services.mongodb_client import MongoDBClient  # noqa
            mongo    = MongoDBClient.get_instance()
            document = mongo.contenu.find_one({"_id": granule.mongo_contenu_id})
            if document:
                return document.get("contenu_html", f"<p>{granule.titre}</p>")
        except Exception as exc:
            import logging
            logging.getLogger("xcsm.serializer").warning(
                "[GranuleSerializer] Erreur MongoDB pour granule '%s' : %s",
                granule.id, exc,
            )

        # Fallback : titre en paragraphe
        return f"<p>{granule.titre}</p>"


class SousSectionPluginSerializer(serializers.ModelSerializer):
    granules = GranulePluginSerializer(many=True, read_only=True)

    class Meta:
        model  = SousSection
        fields = ["id", "titre", "numero", "granules"]


class SectionPluginSerializer(serializers.ModelSerializer):
    sous_sections = SousSectionPluginSerializer(many=True, read_only=True)

    class Meta:
        model  = Section
        fields = ["id", "titre", "numero", "sous_sections"]


class ChapitrePluginSerializer(serializers.ModelSerializer):
    sections = SectionPluginSerializer(many=True, read_only=True)

    class Meta:
        model  = Chapitre
        fields = ["id", "titre", "numero", "sections"]


class PartiePluginSerializer(serializers.ModelSerializer):
    chapitres = ChapitrePluginSerializer(many=True, read_only=True)

    class Meta:
        model  = Partie
        fields = ["id", "titre", "numero", "chapitres"]


class CoursArbreCompletSerializer(serializers.ModelSerializer):
    """
    Serialiseur de l'arbre COMPLET d'un cours avec tout le contenu HTML resolu.

    Utilise par l'endpoint :
        GET /api/v1/contenu/cours/{id}/

    Ce serialiseur est volontairement non paginé : il retourne tout l'arbre
    en une seule reponse pour permettre un stockage atomique cote MySQL.
    Pour les cours tres volumineux (> 500 granules), envisager une pagination
    par Partie en Phase 2.
    """

    parties        = PartiePluginSerializer(many=True, read_only=True)
    matiere_code   = serializers.SerializerMethodField()
    enseignant_id  = serializers.SerializerMethodField()

    class Meta:
        model  = Cours
        fields = [
            "id",
            "titre",
            "description",
            "matiere_code",
            "enseignant_id",
            "parties",
        ]

    def get_matiere_code(self, cours) -> str | None:
        """Retourne le code de la matiere associee au cours."""
        matiere = getattr(cours, "matiere", None)
        return str(matiere.code) if matiere else None

    def get_enseignant_id(self, cours) -> str | None:
        """Retourne l'UUID de l'enseignant createur."""
        enseignant = getattr(cours, "enseignant", None)
        return str(enseignant.id) if enseignant else None
