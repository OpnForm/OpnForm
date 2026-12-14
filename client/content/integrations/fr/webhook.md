---
title: "Notifications par webhook"
slug: webhook
summary: "Envoyez les réponses OpnForm vers une URL de votre choix pour alimenter une application ou déclencher une automatisation."
icon: i-material-symbols-webhook
color: blue
featured: false
order: 3
seoTitle: "Notifications par webhook et OpnForm"
seoDescription: "Envoyez les réponses OpnForm vers une URL de votre choix pour alimenter une application ou déclencher une automatisation."
highlights:
  - "Requêtes HTTP POST"
  - "En-têtes personnalisés"
  - "Configuration d’un secret de signature"
heroImage: /img/pages/integrations/webhook-hero.webp
heroImageAlt: "Un webhook transmet une réponse OpnForm à un service externe."
published: true
---

## Envoyez les réponses à votre propre service

À chaque envoi de formulaire, OpnForm transmet les données de la réponse à l’URL que vous configurez. Le service destinataire décide comment valider les données et quelle action effectuer. Vous pouvez configurer un secret de signature et des en-têtes personnalisés.

## Exemples d’utilisation

- **Réception des demandes en interne.** Faites créer un dossier à partir d’un formulaire public. Votre service peut déterminer l’équipe responsable, appliquer vos règles métier et rattacher la réponse à un dossier existant.
- **Automatisation.** Envoyez la réponse à une plateforme d’automatisation. Transformez les données et transmettez les champs utiles à votre CRM, à un tableur ou à votre outil d’assistance.
- **Application métier.** Utilisez les données d’un formulaire d’inscription ou de demande pour créer ou mettre à jour un enregistrement dans un logiciel que vous utilisez déjà.

## Configurer un webhook

1. Préparez une URL accessible qui accepte les requêtes POST et traite les données envoyées par OpnForm.
2. Dans l’onglet **Intégrations** du formulaire, ajoutez une notification par webhook et renseignez cette URL.
3. Configurez un secret de signature ou des en-têtes personnalisés si le service destinataire les exige.
4. Envoyez une réponse de test et examinez la requête reçue avant d’activer le webhook en production.

## Fiabiliser le service destinataire

Validez les requêtes avant de les traiter et gardez les identifiants hors des pages publiques. Si une requête est reçue plusieurs fois, son traitement ne doit pas créer de doublons. Appuyez-vous sur un exemple réel pour vérifier les noms et la structure des champs. Surveillez l’envoi depuis OpnForm et l’exécution de l’action en aval. Une réponse bien reçue dans OpnForm ne garantit pas que l’action suivante a abouti.

## Questions fréquentes

### Le webhook fonctionne-t-il avec toutes les API ?

Le destinataire doit accepter la requête et comprendre les données reçues. Certaines API nécessitent un intermédiaire pour adapter leur format.

### La synchronisation est-elle bidirectionnelle ?

OpnForm transmet les nouvelles réponses. Les modifications dans l’application destinataire ne sont pas répercutées automatiquement dans OpnForm.

Pour créer un scénario visuel, découvrez [Make](/fr/integrations/make) ou [n8n](/fr/integrations/n8n).
