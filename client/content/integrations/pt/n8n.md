---
title: "Integração n8n"
slug: n8n
summary: "Acione uma automação n8n com as respostas do formulário OpnForm."
icon: i-simple-icons-n8n
color: orange
featured: false
order: 8
seoTitle: "Integração n8n e OpnForm"
seoDescription: "Acione uma automação n8n com as respostas do formulário OpnForm."
highlights:
  - "Acione cada resposta"
  - "Roteamento por condição"
  - "Conectando-se a APIs"
heroImage: /img/pages/integrations/n8n-hero.webp
heroImageAlt: "Uma resposta OpnForm alimenta um cenário n8n conectado a vários serviços."
published: true
---

## Trate as respostas de acordo com suas regras

Prepare dados para uma API interna, separe as solicitações por tipo ou preencha uma planilha de leads antes de passá-la para sua equipe. O formulário coleta respostas. No n8n você escolhe como processá-los e para onde enviá-los.

## Conecte n8n

Comece pela [integração do OpnForm no n8n](https://n8n.io/integrations/opnform-trigger/).

1. Adicione o gatilho **OpnForm Trigger** a um cenário n8n.
2. Configure a conexão e selecione seu formulário seguindo as instruções do nó.
3. Envie uma resposta de teste. Inspecione os dados e conecte os nós de processamento e destino.
4. Teste cada ramificação antes de ativar o cenário. Em seguida, visualize o histórico de execução em n8n.

## O que conferir antes de ativar a integração

Separe os destinos de teste e produção. Valide os dados antes de chamar uma API interna e evite duplicatas quando uma execução for repetida. Se você hospeda o n8n, confirme que o serviço que envia os eventos consegue acessar o gatilho.

## Posso usar um webhook genérico?

Sim. Configure um nó **Webhook** em n8n e adicione [um webhook OpnForm](/pt/integrations/webhook) com seu URL. Planeje campos vazios e múltiplas escolhas antes de ativar o cenário.
