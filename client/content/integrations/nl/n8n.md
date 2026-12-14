---
title: "n8n-integratie"
slug: n8n
summary: "Activeer een n8n-automatisering met uw OpnForm-formulierreacties."
icon: i-simple-icons-n8n
color: orange
featured: false
order: 8
seoTitle: "n8n- en OpnForm-integratie"
seoDescription: "Activeer een n8n-automatisering met uw OpnForm-formulierreacties."
highlights:
  - "Trigger bij elke reactie"
  - "Routering op voorwaarde"
  - "Verbinding maken met API's"
heroImage: /img/pages/integrations/n8n-hero.webp
heroImageAlt: "Een OpnForm-antwoord voedt een n8n-scenario dat is verbonden met meerdere services."
published: true
---

## Behandel reacties volgens uw regels

Bereid gegevens voor voor een interne API, scheid verzoeken per type, of vul een leadsheet in voordat u deze aan uw team doorgeeft. Het formulier verzamelt reacties. In n8n kies je hoe je ze verwerkt en waar je ze naartoe stuurt.

## Sluit n8n aan

Open eerst de [OpnForm-integratie in n8n](https://n8n.io/integrations/opnform-trigger/).

1. Voeg de **OpnForm Trigger**-trigger toe aan een n8n-scenario.
2. Zet ​​de verbinding op en selecteer uw formulier volgens de knooppuntinstructies.
3. Stuur een testantwoord. Inspecteer de gegevens en verbind vervolgens de verwerkings- en bestemmingsknooppunten.
4. Test elke tak voordat u het scenario activeert. Bekijk vervolgens de uitvoeringsgeschiedenis in n8n.

## Controles voordat je de integratie in gebruik neemt

Houd test- en productiebestemmingen gescheiden. Valideer gegevens voordat je interne API’s aanroept en voorkom duplicaten als een uitvoering wordt herhaald. Host je n8n zelf, zorg dan dat de dienst die gebeurtenissen verstuurt de trigger kan bereiken.

## Kan ik een generieke webhook gebruiken?

Ja. Configureer een **Webhook**-knooppunt in n8n en voeg vervolgens [een OpnForm-webhook](/nl/integrations/webhook) toe met de bijbehorende URL. Houd rekening met lege velden en meerdere keuzes voordat u het scenario activeert.
