# Neurona Virtual · Plugins para Moodle

| Plugin | Carpeta |
|---|---|
| Neurona Dashboard | `plugins/local_neuronadash` |
| Bloque Neurona Dashboard | `plugins/block_neuronadash` |
| Neurona Certificados | `plugins/local_neuronacert` |

## Cómo llega un cambio a los clientes

1. Se sube el cambio a `main`, con `$plugin->version` más alta en `version.php`.
2. GitHub lo revisa, lo empaqueta y lo pone en el canal **prueba**. El campus de Neurona lo instala en la siguiente hora.
3. Lo revisas en el campus.
4. En GitHub: **Actions → 2. Aprobar para clientes → Run workflow**. Pasa al canal **estable** y cada cliente lo instala esa noche.

## Qué hace cada servidor

`herramientas/actualizar.php` se ejecuta con cron. Solo toca los plugins de Neurona:

- Comprueba la huella de cada paquete antes de instalarlo.
- No hace nada si el Moodle tiene otra actualización pendiente.
- Guarda una copia de la versión anterior (las 5 últimas, en `copias/`).
- Si la actualización falla antes de que Moodle registre la versión nueva, vuelve a la anterior. En cualquier fallo queda en pausa (archivo `PAUSA`).
- Solo escribe cuando actualiza o falla, así que cPanel manda correo solo en esos casos. Todo queda en `registro.log`.

La copia es de los archivos de los plugins, no de la base de datos. Mantén las copias de seguridad normales del hosting.

## Instalarlo en un sitio nuevo (cPanel)

1. En el Administrador de archivos crea `/home/USUARIO/neurona`, **fuera** de `public_html`.
2. Sube `actualizar.php` y `config.ejemplo.ini`, y renombra este último a `config.ini`.
3. En `config.ini` completa `repositorio`, `canal` y `moodle` (la carpeta donde está el `config.php` de Moodle; en el campus es la raíz de la cuenta). Para que instale los plugins por primera vez, pon `instalar_faltantes = yes`.
4. En **Trabajos de cron** agrega (ajusta la versión de PHP a la del sitio):

       /usr/local/bin/ea-php82 /home/USUARIO/neurona/actualizar.php

   Campus: cada hora (`17 * * * *`). Clientes: cada noche (`23 3 * * *`).

Para ver qué haría sin cambiar nada, agrega `--probar` al final. Para detener un sitio, crea un archivo llamado `PAUSA` en esa carpeta.

## Seguridad

Quien pueda escribir en este repositorio puede instalar código en todos los sitios. Activa la verificación en dos pasos en GitHub y no des permiso de escritura a nadie más.
