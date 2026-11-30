# Module d'exemple

Modèle minimal et installable du contrat d'extension ([docs/contrat-modules.md](../../../../docs/contrat-modules.md)).

- `desc.xml` : identité, version, schéma, point d'accroche public et entrée de Configuration.
- `database/example_notes/` : une table décrite en `desc.csv`, qui appartient à ce module seul.
- `hook.php` : contribue à l'emplacement `content_after` des articles publiés, jamais sur un brouillon, un aperçu, une erreur ou une liste.
- `config.php` : page de réglage réservée à l'administrateur, protégée par jeton CSRF.
- `lang/` : tous les libellés en français et en anglais.

Il sert aussi de base aux modules fautifs du test `tools/smoke_test_module_conformity.php`.
