---
title: "n8n-Integration"
slug: n8n
summary: "Lösen Sie eine n8n-Automatisierung mit Ihren OpnForm-Formularantworten aus."
icon: i-simple-icons-n8n
color: orange
featured: false
order: 8
seoTitle: "n8n- und OpnForm-Integration"
seoDescription: "Lösen Sie eine n8n-Automatisierung mit Ihren OpnForm-Formularantworten aus."
highlights:
  - "Triggern Sie bei jeder Antwort"
  - "Routing nach Bedingung"
  - "Verbindung zu APIs herstellen"
heroImage: /img/pages/integrations/n8n-hero.webp
heroImageAlt: "Eine OpnForm-Antwort speist ein n8n-Szenario, das mit mehreren Diensten verbunden ist."
published: true
---

## Behandeln Sie Antworten gemäß Ihren Regeln

Bereiten Sie Daten für eine interne API vor, trennen Sie Anfragen nach Typ oder füllen Sie ein Leadsheet aus, bevor Sie es an Ihr Team weitergeben. Das Formular sammelt Antworten. In n8n entscheiden Sie, wie Sie sie verarbeiten und wohin Sie sie senden möchten.

## n8n anschließen

Öffnen Sie zuerst die [OpnForm-Integration in n8n](https://n8n.io/integrations/opnform-trigger/).

1. Fügen Sie den **OpnForm Trigger**-Trigger zu einem n8n-Szenario hinzu.
2. Richten Sie die Verbindung ein und wählen Sie Ihr Formular gemäß den Knotenanweisungen aus.
3. Senden Sie eine Testantwort. Überprüfen Sie die Daten und verbinden Sie dann die Verarbeitungs- und Zielknoten.
4. Testen Sie jeden Zweig, bevor Sie das Szenario aktivieren. Sehen Sie sich dann den Ausführungsverlauf in n8n an.

## Was Sie vor der Inbetriebnahme prüfen sollten

Trennen Sie Test- und Produktivziele. Prüfen Sie Daten vor Aufrufen interner APIs und vermeiden Sie Duplikate bei wiederholter Ausführung. Beim Selbsthosting von n8n muss der auslösende Endpunkt für den Dienst erreichbar sein, der die Ereignisse sendet.

## Kann ich einen generischen Webhook verwenden?

Ja. Konfigurieren Sie einen **Webhook**-Knoten in n8n und fügen Sie dann [einen OpnForm-Webhook](/de/integrations/webhook) mit seiner URL hinzu. Planen Sie leere Felder und mehrere Auswahlmöglichkeiten ein, bevor Sie das Szenario aktivieren.
