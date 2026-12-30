# Référence SeeWorld pour Tom Bigot

SeeWorld est la référence graphique et administrative du portfolio. La [charte graphique](https://seeworld.fr/charte-graphique.html) décrit les règles du groupe et la [feuille de référence](https://github.com/TakDai/SeeWorld/blob/main/seeworld.css) fournit les variables et composants.

## Application au portfolio

Le portfolio conserve sa présentation neutre, sa police Glacial Indifference et ses bordures pointillées. Les variantes des pages de projet restent définies dans `src/styles/couleurs.css`.

Le composant `src/components/LiensInformations.astro` affiche les liens publics depuis `src/data/informationsSite.ts`. Il propose les mentions, la confidentialité, les cookies, les conditions, le contact, la charte et le lien SeeWorld. Le contenu juridique reste dans `src/pages/mentions-legales.astro`. Les conditions de vente liées depuis cette page restent hébergées sur SeeWorld.

Le portfolio ne présente pas de connexion publique générale. Les espaces techniques et les parcours existants conservent leurs règles propres.

## Avant publication

1. Vérifier les coordonnées de l’éditeur, les hébergeurs et les traitements décrits dans les mentions.
2. Vérifier les liens et les ancres après compilation.
3. Contrôler au clavier et sur écran étroit la navigation du pied de page.
4. Vérifier le choix vidéo et son retrait sur une session vierge.
5. Contrôler la version effectivement servie après un déploiement autorisé.

`npm run build` exécute les contrôles de navigation après la compilation. Pour les relancer sur une compilation existante, utiliser `npm run test:informations`.

Les contrôles automatisés couvrent les liens et ancres locaux de plusieurs pages. Les textes juridiques, services tiers, contrastes et parcours interactifs demandent aussi une vérification humaine.
