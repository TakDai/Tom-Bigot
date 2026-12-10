---
titre: "CursorHunter"
resume: "Jeu multijoueur en ligne en temps réel : dans une arène 16:9, chaque joueur traque et clique sur les curseurs adverses, avec parade, brouillard de guerre et salons privés."
nature: "création"
statut: "en cours"
annee: 2026
domaines: ["Jeu multijoueur", "Temps réel", "Node.js / Socket.IO", "Canvas HTML5"]
lien: "https://cursorhunter.tom-bigot.fr"
github: "https://github.com/TakDai/CursorHunter"
ordre: 85
---

**CursorHunter** est un **jeu multijoueur en ligne en temps réel**, jouable directement dans le navigateur, sans installation. Dans une arène fixe au format 16:9, les joueurs s'affrontent en traquant les curseurs adverses : un clic au pixel près sur la pointe d'un adversaire l'élimine.

### Les mécaniques de jeu

* **Une arène équitable** : coordonnées virtuelles fixes (1920 × 1080) adaptées à tous les écrans, la précision est la même quelle que soit la résolution.
* **Attaque et parade** : clic gauche pour attaquer, clic droit pour déployer un bouclier hexagonal de 450 ms qui étourdit l'assaillant.
* **Risque et récompense** : chaque élimination fait grossir votre curseur de 12 %, plus vous gagnez, plus vous devenez une cible facile.
* **Brouillard de guerre** : chaque joueur ne voit les autres que dans un rayon autour de son curseur.
* **Salons publics et privés** : matchmaking rapide, liste des salons en direct, ou arène privée avec un code à 4 lettres à partager.
* **Réapparition** : écran d'élimination avec les statistiques de la partie, puis retour en jeu avec un bouclier d'invulnérabilité.

### Technique

Serveur **Node.js** et **Socket.IO** faisant autorité sur les collisions (calcul géométrique précis côté serveur), rendu **Canvas HTML5** côté client et déploiement derrière **Nginx**.
