---
title: "Notifiche webhook"
slug: webhook
summary: "Invia risposte OpnForm a un URL di tua scelta per popolare un'app o attivare un'automazione."
icon: i-material-symbols-webhook
color: blue
featured: false
order: 3
seoTitle: "Notifiche tramite webhook e OpnForm"
seoDescription: "Invia risposte OpnForm a un URL di tua scelta per popolare un'app o attivare un'automazione."
highlights:
  - "Richieste HTTP POST"
  - "Intestazioni personalizzate"
  - "Impostazione di un segreto di firma"
heroImage: /img/pages/integrations/webhook-hero.webp
heroImageAlt: "Un webhook trasmette una risposta OpnForm a un servizio esterno."
published: true
---

## Invia le risposte a un tuo servizio

A ogni invio del modulo, OpnForm inoltra i dati della risposta all’URL che configuri. Il servizio ricevente decide come validarli e quale azione eseguire. Puoi configurare un segreto per la firma e intestazioni personalizzate.

## Esempi d’uso

- **Gestione interna delle richieste.** Crea una pratica a partire da un modulo pubblico. Il tuo servizio può individuare il team responsabile, applicare le regole e associare la risposta a una pratica esistente.
- **Automazione.** Invia la risposta a una piattaforma di automazione. Trasforma i dati e inoltra i campi necessari al CRM, a un foglio di calcolo o a uno strumento di assistenza.
- **Applicazione personalizzata.** Usa i dati di un modulo d’iscrizione o di richiesta per creare o aggiornare un record in un’applicazione che usi già.

## Configura un webhook

1. Prepara un URL accessibile che accetti richieste POST ed elabori i dati di OpnForm.
2. Nella scheda **Integrazioni** del modulo, aggiungi una notifica webhook e inserisci l’URL.
3. Configura un segreto per la firma o intestazioni personalizzate se richiesti dal servizio ricevente.
4. Invia una risposta di prova e controlla la richiesta ricevuta prima di attivare il webhook in produzione.

## Rendi affidabile il servizio ricevente

Valida le richieste prima di elaborarle e tieni le credenziali fuori dalle pagine pubbliche. Se una richiesta arriva più volte, l’elaborazione non deve creare duplicati. Usa una richiesta reale come esempio per controllare i nomi e la struttura dei campi. Monitora sia l’invio da OpnForm sia l’elaborazione a destinazione. Una risposta registrata in OpnForm non garantisce che l’azione successiva sia stata eseguita.

## Domande frequenti

### Il webhook funziona con qualsiasi API?

Il destinatario deve accettare la richiesta e saper interpretare i dati ricevuti. Alcune API richiedono un passaggio intermedio per adattare il formato.

### La sincronizzazione è bidirezionale?

OpnForm invia le risposte. Le modifiche apportate nell’applicazione ricevente non vengono sincronizzate automaticamente con OpnForm.

Per creare un flusso visivo, scopri [Make](/it/integrations/make) o [n8n](/it/integrations/n8n).
