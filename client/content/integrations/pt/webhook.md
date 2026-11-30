---
title: "Notificações de webhook"
slug: webhook
summary: "Envie respostas OpnForm para um URL de sua escolha para preencher um aplicativo ou acionar uma automação."
icon: i-material-symbols-webhook
color: blue
featured: false
order: 3
seoTitle: "Notificações por webhook e OpnForm"
seoDescription: "Envie respostas OpnForm para um URL de sua escolha para preencher um aplicativo ou acionar uma automação."
highlights:
  - "Solicitações HTTP POST"
  - "Cabeçalhos personalizados"
  - "Configurando um segredo de assinatura"
heroImage: /img/pages/integrations/webhook-hero.webp
heroImageAlt: "Um webhook transmite uma resposta OpnForm para um serviço externo."
published: true
---

## Envie as respostas para um serviço seu

A cada envio do formulário, o OpnForm envia os dados da resposta para a URL configurada. O serviço receptor decide como validar os dados e qual ação executar. É possível configurar um segredo de assinatura e cabeçalhos personalizados.

## Exemplos de uso

- **Gestão interna de solicitações.** Crie um registro com os dados de um formulário público. Seu serviço pode identificar a equipe responsável, aplicar regras e associar a resposta a um caso existente.
- **Automação.** Envie a resposta para uma plataforma de automação. Transforme os dados e encaminhe os campos necessários para um CRM, uma planilha ou uma ferramenta de atendimento.
- **Aplicativo próprio.** Use os dados de um formulário de cadastro ou solicitação para criar ou atualizar um registro em um sistema que você já usa.

## Configure um webhook

1. Prepare uma URL acessível que aceite requisições POST e processe os dados do OpnForm.
2. Na aba **Integrações** do formulário, adicione uma notificação por webhook e informe a URL.
3. Configure um segredo de assinatura ou cabeçalhos personalizados se o serviço receptor exigir.
4. Envie uma resposta de teste e confira a requisição recebida antes de ativar o webhook em produção.

## Garanta a confiabilidade do serviço receptor

Valide as requisições antes de processá-las e mantenha as credenciais fora de páginas públicas. Se uma requisição chegar mais de uma vez, o processamento não deve criar registros duplicados. Confira uma requisição real para verificar os nomes e a estrutura dos campos. Monitore tanto o envio pelo OpnForm quanto o processamento no destino. Uma resposta recebida no OpnForm não garante que a próxima ação tenha sido executada.

## Perguntas frequentes

### O webhook funciona com qualquer API?

O receptor precisa aceitar a requisição e entender os dados enviados. Algumas APIs exigem uma etapa intermediária para adaptar o formato.

### A sincronização é bidirecional?

O OpnForm envia as respostas. Alterações no aplicativo receptor não são sincronizadas automaticamente com o OpnForm.

Para criar um fluxo visual, conheça [Make](/pt/integrations/make) ou [n8n](/pt/integrations/n8n).
