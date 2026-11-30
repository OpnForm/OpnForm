---
title: "Intégration Make"
slug: make
summary: "Créez un scénario Make pour répartir et traiter les réponses OpnForm dans plusieurs outils."
icon: i-heroicons-bolt-20-solid
color: violet
featured: false
order: 10
seoTitle: "Intégration Make et OpnForm"
seoDescription: "Créez un scénario Make pour répartir et traiter les réponses OpnForm dans plusieurs outils."
highlights:
  - "Scénarios en plusieurs étapes"
  - "Routage selon les réponses"
  - "Transformation des données"
heroImage: /img/pages/integrations/make-hero.webp
heroImageAlt: "Un scénario Make transmet une demande à l’équipe commerciale ou à l’assistance."
published: true
---

## Orientez chaque réponse vers la bonne action

Séparez les demandes commerciales des demandes d’assistance, préparez les listes d’inscrits à un événement ou reformatez les données avant de créer une fiche. Dans Make, chaque branche peut correspondre à un choix fait dans le formulaire.

## Connecter Make

Commencez par [l’intégration OpnForm dans Make](https://www.make.com/en/hq/app-invitation/1b83982e264d282615eefd213de7113c).

1. Ouvrez l’invitation de l’application OpnForm pour Make et ajoutez-la à votre compte si nécessaire.
2. Créez un scénario et configurez le déclencheur de nouvelle réponse. Vous pouvez aussi utiliser un webhook de réception.
3. Envoyez une réponse de test, puis associez ses champs aux entrées de vos modules.
4. Testez chaque branche et vérifiez les données créées avant d’activer le scénario.

## Points à vérifier avant la mise en service

Choisissez un champ qui détermine la branche du scénario et définissez le traitement des valeurs vides ou inattendues. Testez chaque branche avec une réponse différente et consultez l’historique des exécutions pour identifier l’étape qui pose problème.

## Peut-on passer par un webhook ?

Oui. Ajoutez [un webhook OpnForm](/fr/integrations/webhook) avec l’URL de réception de Make. Choisissez quelques réponses représentatives pour vérifier les branches, notamment le cas où un champ facultatif est vide.
