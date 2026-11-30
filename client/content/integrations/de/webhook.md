---
title: "Webhook-Benachrichtigungen"
slug: webhook
summary: "Senden Sie OpnForm-Antworten an eine URL Ihrer Wahl, um eine App zu füllen oder eine Automatisierung auszulösen."
icon: i-material-symbols-webhook
color: blue
featured: false
order: 3
seoTitle: "Benachrichtigungen per Webhook und OpnForm"
seoDescription: "Senden Sie OpnForm-Antworten an eine URL Ihrer Wahl, um eine App zu füllen oder eine Automatisierung auszulösen."
highlights:
  - "HTTP-POST-Anfragen"
  - "Benutzerdefinierte Header"
  - "Einrichten eines Signaturgeheimnisses"
heroImage: /img/pages/integrations/webhook-hero.webp
heroImageAlt: "Ein Webhook übermittelt eine OpnForm-Antwort an einen externen Dienst."
published: true
---

## Senden Sie Formularantworten an Ihren eigenen Dienst

Bei jeder Einsendung sendet OpnForm die Antwortdaten an die von Ihnen eingerichtete URL. Der empfangende Dienst entscheidet, wie die Daten geprüft werden und welche Aktion folgt. Sie können einen Signaturschlüssel und benutzerdefinierte HTTP-Header konfigurieren.

## Anwendungsbeispiele

- **Interne Anfragen bearbeiten.** Lassen Sie aus einem öffentlichen Formular einen Vorgang anlegen. Ihr Dienst kann das zuständige Team ermitteln, Regeln anwenden und die Antwort einem bestehenden Vorgang zuordnen.
- **Abläufe automatisieren.** Leiten Sie die Antwort an eine Automatisierungsplattform weiter. Bereiten Sie die Daten auf und übertragen Sie ausgewählte Felder an ein CRM, eine Tabelle oder ein Support-Tool.
- **Eigene Anwendung anbinden.** Verwenden Sie die Daten aus einem Anmelde- oder Anfrageformular, um einen Eintrag in Ihrer bestehenden Software anzulegen oder zu aktualisieren.

## Webhook einrichten

1. Stellen Sie eine erreichbare URL bereit, die POST-Anfragen akzeptiert und die Daten von OpnForm verarbeitet.
2. Fügen Sie im Formular unter **Integrationen** eine Webhook-Benachrichtigung hinzu und tragen Sie die URL ein.
3. Konfigurieren Sie einen Signaturschlüssel oder benutzerdefinierte Header, falls der empfangende Dienst dies erfordert.
4. Senden Sie eine Testantwort und prüfen Sie die eingehende Anfrage vor dem Einsatz im laufenden Betrieb.

## Den Empfang zuverlässig gestalten

Prüfen Sie Anfragen vor der Verarbeitung und halten Sie Zugangsdaten von öffentlichen Seiten fern. Wird eine Anfrage mehrfach zugestellt, darf kein doppelter Eintrag entstehen. Prüfen Sie anhand einer echten Beispielanfrage die Feldnamen und die Datenstruktur. Überwachen Sie den Versand aus OpnForm und die Verarbeitung beim Empfänger. Eine erfolgreiche Formulareinsendung garantiert nicht, dass die anschließende Aktion ausgeführt wurde.

## Häufige Fragen

### Funktioniert der Webhook mit jeder API?

Der Empfänger muss die Anfrage annehmen und die gelieferten Daten verstehen. Manche APIs benötigen einen Zwischenschritt, der das Format anpasst.

### Werden Daten in beide Richtungen synchronisiert?

OpnForm sendet Formularantworten. Änderungen im Zielsystem werden nicht automatisch mit OpnForm synchronisiert.

Visuelle Abläufe können Sie mit [Make](/de/integrations/make) oder [n8n](/de/integrations/n8n) erstellen.
