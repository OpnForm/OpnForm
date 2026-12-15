---
title: "Integración con Make"
slug: make
summary: "Cree un escenario Make para distribuir y procesar respuestas OpnForm en múltiples herramientas."
icon: i-heroicons-bolt-20-solid
color: violet
featured: false
order: 10
seoTitle: "Integración de Make con OpnForm"
seoDescription: "Cree un escenario Make para distribuir y procesar respuestas OpnForm en múltiples herramientas."
highlights:
  - "Escenarios de varios pasos"
  - "Enrutamiento según las respuestas."
  - "Transformación de datos"
heroImage: /img/pages/integrations/make-hero.webp
heroImageAlt: "Un escenario Make envía una solicitud al equipo de ventas o al soporte."
published: true
---

## Dirija cada respuesta hacia la acción correcta

Separe las consultas de ventas de las solicitudes de soporte, prepare listas de inscritos en eventos o vuelva a formatear los datos antes de crear una lista. En Make, cada rama puede corresponder a una elección realizada en el formulario.

## Conecte Make

Empieza por [la integración de OpnForm en Make](https://www.make.com/en/hq/app-invitation/1b83982e264d282615eefd213de7113c).

1. Abra la invitación de la aplicación OpnForm para Make y agréguela a su cuenta si es necesario.
2. Cree un escenario y configure el nuevo activador de respuesta. También puede utilizar un webhook de recepción.
3. Envíe una respuesta de prueba, luego asocie sus campos con las entradas de su módulo.
4. Pruebe cada rama y verifique los datos creados antes de activar el escenario.

## Qué comprobar antes de activar la integración

Elige un campo que determine la rama del escenario y define cómo tratar los valores vacíos o inesperados. Prueba cada rama con una respuesta distinta. Consulta el historial de ejecuciones para identificar en qué paso hay un problema.

## ¿Podemos utilizar un webhook?

Sí. Agregue [un webhook OpnForm](/es/integrations/webhook) con la URL de recepción de Make. Elija algunas respuestas representativas para probar las ramas del escenario, incluido el caso en el que un campo opcional está vacío.
