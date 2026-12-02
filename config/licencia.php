<?php

/*
| Licencia de la instalación (clientes en renta). La controla el panel de Solutions GT:
| Nexus le pregunta su estado cada pocas horas y guarda la respuesta en la tabla «licencia».
| Sin URL del panel, la instalación no consulta a nadie: solo vale lo que diga
| `php artisan nexus:licencia` (y sin fila en «licencia», no hay restricción alguna).
| Ver docs/instalacion-clientes/licencia.md.
*/

return [
    // URL base del panel, p. ej. https://solutionsgt.com (sin barra al final).
    'url' => rtrim((string) env('NEXUS_LICENCIA_URL', ''), '/'),

    // Identificador de esta instalación en el panel (normalmente el nombre corto: «acme»).
    'id' => (string) env('NEXUS_LICENCIA_ID', ''),

    // Token propio de esta instalación (lo da el panel). Solo sirve para consultar su estado.
    'token' => (string) env('NEXUS_LICENCIA_TOKEN', ''),

    // Clave pública Ed25519 del panel (base64). Con ella se comprueba que la respuesta la firmó el panel.
    'clave_publica' => (string) env('NEXUS_LICENCIA_CLAVE_PUBLICA', ''),

    // Cada cuántas horas se consulta el panel (además del aviso inmediato que manda el panel).
    'horas_consulta' => (int) env('NEXUS_LICENCIA_HORAS', 6),

    // Si el panel no respondió, minutos antes de volver a intentar.
    'minutos_reintento' => 15,

    // Versión que se informa al panel (la etiqueta de la imagen de Docker del cliente).
    'version' => (string) env('NEXUS_VERSION', 'desconocida'),
];
