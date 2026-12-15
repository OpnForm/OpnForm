---
title: "Webhook-meldingen"
slug: webhook
summary: "Stuur OpnForm-antwoorden naar een URL naar keuze om een ​​app te vullen of een automatisering te activeren."
icon: i-material-symbols-webhook
color: blue
featured: false
order: 3
seoTitle: "Meldingen via webhook en OpnForm"
seoDescription: "Stuur OpnForm-reacties naar een URL naar keuze om een app te vullen of een automatisering te activeren."
highlights:
  - "HTTP POST-verzoeken"
  - "Aangepaste kopteksten"
  - "Een ondertekeningsgeheim instellen"
heroImage: /img/pages/integrations/webhook-hero.webp
heroImageAlt: "Een webhook verzendt een OpnForm-antwoord naar een externe service."
published: true
---

## Stuur formulierinzendingen naar je eigen dienst

Bij elke inzending stuurt OpnForm de antwoordgegevens naar de URL die je instelt. De ontvangende dienst bepaalt hoe de gegevens worden gevalideerd en welke actie erop volgt. Je kunt een geheim voor de ondertekening en aangepaste HTTP-headers instellen.

## Voorbeelden

- **Interne aanvragen verwerken.** Maak op basis van een openbaar formulier een dossier aan. Je dienst kan het verantwoordelijke team bepalen, regels toepassen en de inzending aan een bestaand dossier koppelen.
- **Taken automatiseren.** Stuur de inzending naar een automatiseringsplatform. Verwerk de gegevens en stuur de relevante velden naar je CRM, een spreadsheet of een supporttool.
- **Een eigen applicatie koppelen.** Gebruik de gegevens van een inschrijf- of aanvraagformulier om een record aan te maken of bij te werken in software die je al gebruikt.

## Stel een webhook in

1. Zorg voor een bereikbare URL die POST-verzoeken accepteert en gegevens van OpnForm verwerkt.
2. Voeg op het tabblad **Integraties** van het formulier een webhookmelding toe en voer de URL in.
3. Stel een geheim voor de ondertekening of aangepaste headers in als de ontvangende dienst die vereist.
4. Verstuur een testinzending en controleer het ontvangen verzoek voordat je de webhook in gebruik neemt.

## Zorg dat de ontvangst betrouwbaar is

Valideer verzoeken vóór verwerking en houd inloggegevens buiten openbare pagina’s. Als een verzoek meermaals aankomt, mag de verwerking geen dubbele records aanmaken. Controleer de veldnamen en gegevensstructuur aan de hand van een echt voorbeeldverzoek. Volg zowel de verzending vanuit OpnForm als de verwerking bij de ontvanger. Een geslaagde inzending in OpnForm betekent nog niet dat de vervolgactie is uitgevoerd.

## Veelgestelde vragen

### Werkt de webhook met elke API?

De ontvanger moet het verzoek accepteren en de gegevens kunnen verwerken. Sommige API’s hebben een tussenstap nodig die het formaat aanpast.

### Worden gegevens in twee richtingen gesynchroniseerd?

OpnForm stuurt inzendingen door. Wijzigingen in de ontvangende applicatie worden niet automatisch gesynchroniseerd met OpnForm.

Gebruik [Make](/nl/integrations/make) of [n8n](/nl/integrations/n8n) om een visuele workflow op te zetten.
