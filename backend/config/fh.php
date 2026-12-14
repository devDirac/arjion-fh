<?php

return [
    // Envío de correos de autorizaciones y resultados
    'notificar_correo' => env('FH_NOTIFICAR_CORREO', true),
    // Plantilla de correo (resources/views/emails/fh.blade.php): firma y texto del pie
    'correo_firma' => env('FH_CORREO_FIRMA', 'DIRAC · Factor Humano'),
    'correo_pie' => env('FH_CORREO_PIE', 'Este mensaje se envió desde Arjion, el sistema de Factor Humano de DIRAC. Si tienes dudas, acércate al equipo de Factor Humano.'),

    // Conexión de solo lectura a Arjion (db_dirac) para fh:migrar-arjion
    'conexion_arjion' => env('FH_CONEXION_ARJION', 'mysql_arjion'),
    // Copia de /var/www/html/sgi-dirac/archivos del servidor de Arjion, para fh:migrar-documentos-arjion
    'archivos_arjion' => env('FH_ARCHIVOS_ARJION'),
    // Copia de /var/www/html/sgi-dirac/uploads/fotos (fotos de los colaboradores)
    'fotos_arjion' => env('FH_FOTOS_ARJION'),

    // Dirección del sistema (va en el correo con el acceso del colaborador)
    // Dirección del sistema (botón de los correos). Vacío: en producción APP_URL (front y API en el mismo dominio)
    'url_sistema' => env('FH_URL_SISTEMA') ?: (env('APP_ENV') === 'production' ? env('APP_URL') : 'http://localhost:3000'),

    // Duración del token de sesión emitido al entrar desde Arjion (minutos)
    'duracion_sesion' => env('FH_DURACION_SESION', 480),

    // Disco y carpeta de documentos del expediente (disco privado, no público)
    'disco_documentos' => env('FH_DISCO_DOCUMENTOS', 'local'),
    'carpeta_documentos' => 'fh/expedientes',

    // Tamaño máximo de archivo en KB
    'max_archivo_kb' => env('FH_MAX_ARCHIVO_KB', 10240),
    'mimes_permitidos' => 'pdf,jpg,jpeg,png',

    // Foto del colaborador
    'max_foto_kb' => env('FH_MAX_FOTO_KB', 5120),
    'foto_lado_px' => 512,

    // Importación de Excel
    'max_filas_importacion' => 1000,

    // Envío masivo: adjuntos y destinatarios por envío
    'max_adjuntos_kb' => env('FH_MAX_ADJUNTOS_KB', 10240),
    'max_destinatarios' => env('FH_MAX_DESTINATARIOS', 2000),

    // Formatos impresos (pie de página como en Arjion). La revisión y fecha las controla Calidad.
    'zona_horaria' => env('FH_ZONA_HORARIA', 'America/Mexico_City'), // para fechas y horas impresas
    'ciudad_documentos' => env('FH_CIUDAD_DOCUMENTOS', 'Ciudad de México'),
    'formatos' => [
        'requisicion' => ['clave' => 'SC-FO-DAF-02', 'revision' => env('FH_FORMATO_REQUISICION_REV', '—'), 'fecha' => env('FH_FORMATO_REQUISICION_FECHA', '—')],
        'notificacion_alta' => ['clave' => 'SC-FO-DAF-03', 'revision' => env('FH_FORMATO_NOTIFICACION_REV', '03'), 'fecha' => env('FH_FORMATO_NOTIFICACION_FECHA', 'Abril 2017')],
        'solicitud_empleo' => ['clave' => env('FH_FORMATO_SOLICITUD_CLAVE', ''), 'revision' => env('FH_FORMATO_SOLICITUD_REV', '—'), 'fecha' => env('FH_FORMATO_SOLICITUD_FECHA', '—')],
    ],
];
