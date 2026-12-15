---
title: "Integrazione n8n"
slug: n8n
summary: "Attiva un'automazione n8n con le risposte del modulo OpnForm."
icon: i-simple-icons-n8n
color: orange
featured: false
order: 8
seoTitle: "Integrazione n8n e OpnForm"
seoDescription: "Attiva un'automazione n8n con le risposte del modulo OpnForm."
highlights:
  - "Attivazione su ogni risposta"
  - "Routing per condizione"
  - "Connessione alle API"
heroImage: /img/pages/integrations/n8n-hero.webp
heroImageAlt: "Una risposta OpnForm alimenta uno scenario n8n connesso a più servizi."
published: true
---

## Tratta le risposte secondo le tue regole

Prepara i dati per un'API interna, separa le richieste per tipo o completa un lead sheet prima di trasmetterlo al tuo team. Il modulo raccoglie le risposte. In n8n scegli tu come elaborarli e dove inviarli.

## Collegare n8n

Inizia da [l’integrazione OpnForm in n8n](https://n8n.io/integrations/opnform-trigger/).

1. Aggiungi il trigger **OpnForm Trigger** a uno scenario n8n.
2. Configura la connessione e seleziona il tuo modulo seguendo le istruzioni nel nodo.
3. Invia una risposta di prova. Ispezionare i dati, quindi collegare i nodi di elaborazione e di destinazione.
4. Testare ogni ramo prima di attivare lo scenario. Quindi visualizza la cronologia delle esecuzioni in n8n.

## Cosa verificare prima di attivare l’integrazione

Separa le destinazioni di prova da quelle di produzione. Valida i dati prima di chiamare API interne ed evita i duplicati se un’esecuzione viene ripetuta. Se ospiti n8n, verifica che il servizio che invia gli eventi possa raggiungere il trigger.

## Posso utilizzare un webhook generico?

Sì. Configura un nodo **Webhook** in n8n, quindi aggiungi [un webhook OpnForm](/it/integrations/webhook) con il relativo URL. Pianifica campi vuoti e scelte multiple prima di attivare lo scenario.
