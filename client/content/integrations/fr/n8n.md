---
title: "Intégration n8n"
slug: n8n
summary: "Déclenchez une automatisation n8n avec les réponses de vos formulaires OpnForm."
icon: i-simple-icons-n8n
color: orange
featured: false
order: 8
seoTitle: "Intégration n8n et OpnForm"
seoDescription: "Déclenchez une automatisation n8n avec les réponses de vos formulaires OpnForm."
highlights:
  - "Déclenchement à chaque réponse"
  - "Routage par condition"
  - "Connexion à des API"
heroImage: /img/pages/integrations/n8n-hero.webp
heroImageAlt: "Une réponse OpnForm alimente un scénario n8n connecté à plusieurs services."
published: true
---

## Traitez les réponses selon vos règles

Préparez les données pour une API interne, séparez les demandes par type ou complétez une fiche de prospect avant de la transmettre à votre équipe. Le formulaire recueille les réponses. Dans n8n, vous choisissez comment les traiter et où les envoyer.

## Connecter n8n

Commencez par [l’intégration OpnForm dans n8n](https://n8n.io/integrations/opnform-trigger/).

1. Ajoutez le déclencheur **OpnForm Trigger** à un scénario n8n.
2. Configurez la connexion et sélectionnez votre formulaire en suivant les instructions du nœud.
3. Envoyez une réponse de test. Inspectez les données, puis connectez les nœuds de traitement et de destination.
4. Testez chaque branche avant d’activer le scénario. Consultez ensuite l’historique d’exécution dans n8n.

## Points à vérifier avant la mise en service

Séparez les destinations de test et de production. Validez les données avant d’appeler une API interne et évitez les doublons si une exécution est relancée. Si vous hébergez n8n, vérifiez que le service qui envoie les événements peut joindre le déclencheur.

## Puis-je utiliser un webhook générique ?

Oui. Configurez un nœud **Webhook** dans n8n, puis ajoutez [un webhook OpnForm](/fr/integrations/webhook) avec son URL. Prévoyez le cas des champs vides et des choix multiples avant d’activer le scénario.
