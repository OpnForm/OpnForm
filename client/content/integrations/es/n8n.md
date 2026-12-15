---
title: "Integración con n8n"
slug: n8n
summary: "Active una automatización n8n con las respuestas del formulario OpnForm."
icon: i-simple-icons-n8n
color: orange
featured: false
order: 8
seoTitle: "Integración de n8n y OpnForm"
seoDescription: "Active una automatización n8n con las respuestas del formulario OpnForm."
highlights:
  - "Activa cada respuesta"
  - "Enrutamiento por condición"
  - "Conexión a API"
heroImage: /img/pages/integrations/n8n-hero.webp
heroImageAlt: "Una respuesta OpnForm alimenta un escenario n8n conectado a múltiples servicios."
published: true
---

## Trate las respuestas de acuerdo con sus reglas

Prepare datos para una API interna, separe las solicitudes por tipo o complete una hoja de referencia antes de pasársela a su equipo. El formulario recoge respuestas. En n8n eliges cómo procesarlos y dónde enviarlos.

## Conecte n8n

Empieza por [la integración de OpnForm en n8n](https://n8n.io/integrations/opnform-trigger/).

1. Agregue el disparador **OpnForm Trigger** a un escenario n8n.
2. Configure la conexión y seleccione su formulario siguiendo las instrucciones en el nodo.
3. Envíe una respuesta de prueba. Inspeccione los datos y luego conecte los nodos de procesamiento y destino.
4. Prueba cada rama antes de activar el escenario. Luego vea el historial de ejecución en n8n.

## Qué comprobar antes de activar la integración

Separa los destinos de prueba y producción. Valida los datos antes de llamar a una API interna y evita crear duplicados si vuelves a ejecutar el flujo. Si alojas n8n, comprueba que el servicio que envía los eventos puede llegar al disparador.

## ¿Puedo utilizar un webhook genérico?

Sí. Configure un nodo **Webhook** en n8n, luego agregue [un webhook OpnForm](/es/integrations/webhook) con su URL. Planifique campos vacíos y múltiples opciones antes de activar el escenario.
