---
title: "Integrazione Make"
slug: make
summary: "Creare uno scenario Make per distribuire ed elaborare le risposte OpnForm su più strumenti."
icon: i-heroicons-bolt-20-solid
color: violet
featured: false
order: 10
seoTitle: "Integrazione di Make con OpnForm"
seoDescription: "Crea uno scenario Make per distribuire ed elaborare le risposte OpnForm su più strumenti."
highlights:
  - "Scenari a più fasi"
  - "Routing in base alle risposte"
  - "Trasformazione dei dati"
heroImage: /img/pages/integrations/make-hero.webp
heroImageAlt: "Uno scenario Make inoltra una richiesta al team di vendita o al supporto."
published: true
---

## Indirizza ogni risposta verso l'azione giusta

Separare le richieste di vendita dalle richieste di supporto, preparare elenchi di registranti di eventi o riformattare i dati prima di creare un elenco. In Make ogni ramo può corrispondere ad una scelta effettuata nel modulo.

## Collegare Make

Inizia da [l’integrazione OpnForm in Make](https://www.make.com/en/hq/app-invitation/1b83982e264d282615eefd213de7113c).

1. Apri l'invito dell'app OpnForm per Make e aggiungilo al tuo account, se necessario.
2. Creare uno scenario e configurare il nuovo trigger di risposta. Puoi anche utilizzare un webhook di ricezione.
3. Invia una risposta di prova, quindi associa i suoi campi agli input del modulo.
4. Testare ogni ramo e verificare i dati creati prima di attivare lo scenario.

## Cosa verificare prima di attivare l’integrazione

Usa un campo per determinare il ramo dello scenario e definisci come gestire valori vuoti o imprevisti. Prova ogni ramo con una risposta diversa e consulta la cronologia delle esecuzioni per individuare il passaggio in cui si verifica il problema.

## Possiamo utilizzare un webhook?

Sì. Aggiungi [un webhook OpnForm](/it/integrations/webhook) con l'URL di ricezione di Make. Scegli alcune risposte rappresentative per provare i rami dello scenario, incluso il caso in cui un campo facoltativo è vuoto.
