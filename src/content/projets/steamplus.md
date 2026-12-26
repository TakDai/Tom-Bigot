---
titre: "SteamPlus"
resume: "Application de bureau native en C++20 pour gérer et optimiser un compte Steam : jeux gratuits et activation de clés en masse, veille des giveaways, statistiques détaillées de la bibliothèque et farm de cartes."
nature: "création"
statut: "en cours"
annee: 2026
domaines: ["Application de bureau", "C++20", "Dear ImGui / ImPlot", "API Steam", "SQLite"]
github: "https://github.com/TakDai/SteamPlus"
lien: "https://steamplus.seeworld.fr"
ordre: 95
---

**SteamPlus** (moteur *SteamVault*) est une **application de bureau native en C++20** qui réunit les outils avancés pour gérer et optimiser un compte **Steam**, sous Windows et Linux.

### Fonctionnalités

* **Jeux gratuits et activation de clés en masse** : découverte des packages gratuits (façon SteamDB), import de listes de SubIDs, réclamation automatique par lots en respectant les limites de Steam, et activation de clés en masse extraites de n'importe quel texte.
* **Veille quotidienne** : jeux gratuits, giveaways, bêtas fermées, clés développeur et promotions à -100 %, agrégés depuis GamerPower, Reddit et le Steam Store, puis classés automatiquement.
* **Statistiques détaillées** : synchronisation de toute la bibliothèque, filtres combinables, backlog, temps de jeu moyen et médian, coût par heure, complétion des succès, graphiques interactifs et export CSV / JSON.
* **Farm de cartes Steam** : scan des badges et idler natif léger, avec une stratégie hybride multi-jeux puis jeu par jeu pour accélérer les drops.

### Technique

Interface **Dear ImGui** et graphiques **ImPlot** sur **GLFW / OpenGL 3**, requêtes réseau **libcurl**, historique persistant **SQLite3**, compilation **CMake** et tests automatisés.
