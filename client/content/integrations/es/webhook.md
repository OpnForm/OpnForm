---
title: "Notificaciones de webhooks"
slug: webhook
summary: "Envíe respuestas OpnForm a una URL de su elección para completar una aplicación o activar una automatización."
icon: i-material-symbols-webhook
color: blue
featured: false
order: 3
seoTitle: "Notificaciones por webhook y OpnForm"
seoDescription: "Envíe respuestas OpnForm a una URL de su elección para completar una aplicación o activar una automatización."
highlights:
  - "Solicitudes HTTP POST"
  - "Encabezados personalizados"
  - "Configurar un secreto de firma"
heroImage: /img/pages/integrations/webhook-hero.webp
heroImageAlt: "Un webhook transmite una respuesta OpnForm a un servicio externo."
published: true
---

## Envía las respuestas a tu propio servicio

Al enviarse un formulario, OpnForm manda los datos de la respuesta a la URL que configures. El servicio receptor decide cómo validarlos y qué acción realizar. Puedes configurar un secreto de firma y cabeceras personalizadas.

## Casos de uso

- **Gestión interna de solicitudes.** Crea un expediente a partir de un formulario público. Tu servicio puede asignar un equipo, aplicar tus reglas y vincular la respuesta con un caso existente.
- **Automatización.** Envía la respuesta a una plataforma de automatización. Transforma los datos y pasa los campos necesarios a un CRM, una hoja de cálculo o una herramienta de soporte.
- **Aplicación propia.** Usa los datos de un formulario de registro o solicitud para crear o actualizar un registro en un sistema que ya utilices.

## Configura un webhook

1. Prepara una URL accesible que acepte solicitudes POST y procese los datos de OpnForm.
2. En la pestaña **Integraciones** del formulario, añade una notificación por webhook e introduce esa URL.
3. Configura un secreto de firma o cabeceras personalizadas si el servicio receptor los necesita.
4. Envía una respuesta de prueba y revisa la solicitud recibida antes de activar el webhook en producción.

## Prepara un receptor fiable

Valida las solicitudes antes de procesarlas y evita exponer credenciales en páginas públicas. Si recibes una solicitud varias veces, su procesamiento no debe crear duplicados. Revisa una solicitud real para comprobar los nombres y la estructura de los campos. Supervisa tanto el envío desde OpnForm como el proceso posterior. Que una respuesta se registre en OpnForm no garantiza que se haya ejecutado la acción siguiente.

## Preguntas frecuentes

### ¿Funciona con cualquier API?

El receptor debe aceptar la solicitud y entender los datos recibidos. Algunas API necesitan un paso intermedio que adapte el formato.

### ¿La sincronización es bidireccional?

OpnForm envía las respuestas. Los cambios que hagas en la aplicación receptora no se sincronizan automáticamente con OpnForm.

Para crear un flujo visual, consulta [Make](/es/integrations/make) o [n8n](/es/integrations/n8n).
