# Terranimo PetsFront (Exercice Front Hyva)

Module Magento 2 autonome pour le parcours frontend "Mes animaux" dans l'espace client.

## Fonctionnement

- La persistance est en base via les tables de `Terranimo_PetManager`.
- Les races sont alimentees automatiquement par le patch `SeedDefaultRaces` (6 races minimum).
- Les ecrans liste/formulaire restent en Alpine.js + Tailwind (compatibles Hyva).

## Parcours pris en charge

1. Acces via "Mon compte > Mes animaux" (client connecte uniquement).
2. Liste des animaux du client connecte avec filtres dynamiques Type/Genre/Race.
3. Ajout / modification avec validation client + validation serveur.
4. Suppression avec confirmation (modale front + POST serveur).

## Verification rapide

1. `bin/magento setup:upgrade`
2. `bin/magento cache:flush`
3. Se connecter en client et ouvrir `petsfront/account/index`.

## Notes

- Les pages login/customer core ne sont pas surchargees par ce module.
- Le module est isole dans `app/code/Terranimo/PetsFront`.
