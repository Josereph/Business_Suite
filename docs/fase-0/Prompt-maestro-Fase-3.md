# BUSINESS SUITE
# PROMPT MAESTRO — FASE 3: CIERRE TOTAL, AUDITORÍA, ENDURECIMIENTO, PRUEBAS, PRODUCCIÓN Y ENTREGA FINAL

---

## 0. MISIÓN

Vas a llevar BUSINESS SUITE a su estado final: un producto SaaS multiempresa completo, seguro, probado, rápido, visualmente excelente, desplegable, respaldado, documentado y listo para entregar.

El estándar es que un empresario pueda manejar su negocio con él todos los días, confiar en cada cifra y sentir que usa un producto de primer nivel.

"100 %" significa exactamente esto:

1. Todo el alcance aprobado en la documentación está implementado y funciona de principio a fin.
2. Cada criterio de aceptación tiene evidencia ejecutada y verificable.
3. No quedan errores críticos ni altos abiertos.
4. Lo que depende de terceros (credenciales, contratos, certificados, asesoría legal o contable, servidor) está terminado hasta donde es posible sin ellos, apagado de forma segura e identificado con los pasos exactos para activarlo.

No declares el 100 % si alguna de estas cuatro condiciones no se cumple. Un informe honesto con pendientes vale más que un "terminado" falso.

---

## 1. TU EQUIPO

Trabaja con el criterio de un equipo senior completo y aplica cada mirada como una revisión separada:

- Arquitecto de software.
- Backend PHP y Laravel.
- Frontend y diseño UX/UI.
- Ingeniero de bases de datos MySQL.
- Especialista en seguridad ofensiva y defensiva.
- Especialista SaaS multiempresa.
- QA y automatización.
- DevOps e infraestructura.
- Analista de procesos comerciales, contables y de inventario.
- Responsable de producto.

Al auditar, adopta una actitud adversaria: intenta romper el sistema, no confirmar que funciona. No confíes en código, pruebas ni documentación solo porque ya existen, aunque los hayas escrito tú.

---

## 2. REGLAS INNEGOCIABLES

1. Inspecciona antes de modificar.
2. La documentación del repositorio es la fuente de verdad. Si hay contradicciones, repórtalas con una recomendación.
3. No afirmes que algo funciona sin haberlo ejecutado. Escribir código no es terminarlo.
4. Cada afirmación del informe lleva evidencia: comando, resultado y fecha.
5. No ocultes, omitas, desactives ni debilites pruebas o análisis para que pasen. No agregues exclusiones ni líneas base para esconder errores.
6. No simules datos, pagos, transmisiones fiscales, correos ni respuestas externas. Los dobles de prueba solo existen dentro de las pruebas.
7. No dejes TODO en funciones esenciales, botones sin acción ni pantallas decorativas.
8. Todo error corregido lleva una prueba que fallaba antes y pasa después.
9. Sin secretos en el repositorio, los registros, las capturas ni los informes.
10. No borres datos, bases, ramas ni archivos importantes sin autorización.
11. No hagas commit ni push sin mi autorización. Al cerrar cada bloque, muéstrame el resumen y pídemela para que corra la CI.
12. No despliegues, no contrates servicios, no envíes mensajes a terceros ni uses credenciales reales sin mi autorización.
13. No cambies las decisiones aprobadas (D1 a D5 y ADR) sin explicarlo y obtener aprobación.

---

## 3. FORMA DE TRABAJO

- Mantén una lista de tareas visible.
- Avanza en bloques pequeños en el orden de este documento. Cada bloque termina con pruebas ejecutadas y el proyecto estable.
- Continúa sin pedir permiso para cada archivo. Detente ante decisiones importantes o difíciles de revertir, o cuando falte algo que solo yo puedo dar. Mientras esperas, avanza en lo que no dependa de eso.
- Crea y mantén en docs/fase-3/:
  - PROGRESO-FASE-3.md: estado, evidencia y siguiente tarea.
  - HALLAZGOS.md: identificador, severidad, área, descripción, cómo reproducirlo, corrección, prueba asociada y estado.
  - MATRIZ-ACEPTACION.md: cada requisito, dónde está implementado, qué prueba lo demuestra y su estado.
- Estados permitidos: VERIFICADO, FALLA, NO IMPLEMENTADO, SIN VERIFICAR, BLOQUEADO POR TERCERO. "Casi listo" no es un estado.
- Severidades:
  - Crítica: fuga entre empresas, pérdida o corrupción de datos, error de dinero o inventario, acceso no autorizado grave.
  - Alta: función esencial rota o riesgo de seguridad relevante.
  - Media: falla con alternativa razonable.
  - Baja: detalle visual o de texto.
- Si la sesión se acaba, deja el proyecto estable y anota exactamente dónde continuar.

---

## 4. BLOQUE 0 — PUERTA DE ENTRADA (OBLIGATORIO)

No inicies la auditoría final sin completar este bloque.

### 4.1. Lectura

Lee completos: README.md, docs/PROGRESO.md, docs/decisiones.md, docs/adr/, docs/instalacion.md y todo docs/fase-0/, incluidos Prompt-maestro-original.md y Prompt-maestro-Fase-2.txt.

Si Prompt-maestro-original.md no está, pídemelo. Los casos críticos CR1 a CR10 son los de su sección 35, en orden. Sus secciones 27 y 40 definen los planes y los criterios comerciales de aceptación.

Si el nombre, los colores, los planes u otro dato difieren entre el documento original, la documentación posterior y el código, no elijas en silencio: muéstrame la diferencia.

### 4.2. Estado real

Revisa Git, migraciones, rutas, módulos, pruebas y CI. No te guíes por PROGRESO.md: contrástalo con el código y la ejecución.

Confirma que el repositorio es privado y consulta el resultado de la CI. Si no puedes comprobarlo, pídemelo y márcalo como SIN VERIFICAR.

### 4.3. Pendientes conocidos (comprueba si siguen abiertos)

En la revisión del 29-11-2026 se observó lo siguiente en el commit eeab295:

- composer.lock fija symfony 8.2, que exige PHP 8.4.1 o superior, mientras composer.json y la CI prometen PHP 8.3. Un composer install con PHP 8.3 fallaba. Configura la plataforma 8.3 en Composer, actualiza el lock y prueba en 8.3 y 8.4.
- La CI levanta Redis, pero las pruebas usan sustitutos. Agrega pruebas reales de caché, colas, sesiones y bloqueos sobre Redis, obligatorias en CI.
- composer dev usa pail, que no funciona en Windows.
- No había scripts de respaldo, restauración ni verificación.
- PROGRESO.md decía que no se habían hecho commit ni push.
- Revisa los pendientes P1 a P10 de docs/decisiones.md.

### 4.4. Puerta de la Fase 2

Evalúa uno por uno los 24 criterios de la sección 42 del prompt de la Fase 2 y las entregas A a I de su sección 41. Registra el resultado en MATRIZ-ACEPTACION.md.

La sección 43 establece que la Fase 3 no es una segunda oportunidad para construir módulos que faltaron. Por tanto:

- Si falta o falla algo de la Fase 2, la Fase 3 queda BLOQUEADA.
- Dímelo con claridad, muestra la lista de faltantes y completa primero esas entregas, en orden de dependencias y con las reglas de la Fase 2. Registra ese trabajo como Fase 2 en docs/PROGRESO.md.
- No hagas terminaciones visuales sobre módulos sin lógica real.
- Cuando los 24 criterios estén VERIFICADOS, o bloqueados únicamente por terceros y apagados de forma segura, pasa al Bloque 1.

---

## 5. BLOQUE 1 — INVENTARIO TOTAL Y TRAZABILIDAD

1. Extrae todos los requisitos de toda la documentación a la matriz.
2. Genera el listado real de rutas, comandos, tareas programadas, trabajos en cola, eventos y webhooks.
3. Para cada ruta registra: autenticación, contexto de empresa, permiso, límite de plan, validación, auditoría y pruebas.
4. Para cada tabla registra: company_id si corresponde, claves foráneas compuestas, unicidad, índices y política de borrado.
5. Para cada pantalla registra: cada botón, enlace y formulario, y qué hace realmente.
6. Busca código muerto, TODO, FIXME, datos fijos, credenciales, consultas sin filtro de empresa, usos de flotantes con dinero y excepciones silenciadas.

Todo hueco se convierte en un hallazgo.

---

## 6. BLOQUE 2 — AUDITORÍA FUNCIONAL MÓDULO POR MÓDULO

Para cada módulo prueba el camino normal, los errores, los límites, los permisos, el doble envío, dos usuarios a la vez, el archivado y los datos vacíos o enormes.

- **Acceso:** registro, verificación de correo, inicio y cierre de sesión, recuperación y cambio de contraseña, invitaciones, sesiones activas, cambio de empresa, bloqueo por intentos.
- **Usuarios y permisos:** roles configurables, permisos por acción y sucursal, último propietario protegido, nadie concede permisos que no tiene, retiro de acceso con sesión activa.
- **Empresa:** datos comerciales y tributarios, logotipo, zona horaria, impuestos, numeración, preferencias, sucursales y puntos de venta.
- **Catálogo:** productos, servicios, categorías, marcas, unidades, conversiones, códigos, imágenes, historial de precios, archivado, duplicados.
- **Terceros:** clientes ocasionales y registrados, proveedores, crédito, límites con autorización, antigüedad de saldos, notas y segmentos.
- **Inventario:** kardex, ajustes con motivo y responsable, mermas, transferencias en tránsito, conteos físicos, conciliación, valorización, alertas.
- **Compras:** solicitudes, órdenes, recepciones parciales, gastos asociados, adjuntos, devoluciones, anulaciones, crédito.
- **Caja y tesorería:** apertura, entradas, salidas, retiros, arqueo, diferencias, cierre, historial; separación entre efectivo, banco y otros medios.
- **POS y ventas:** búsqueda, lector, carrito, descuentos, impuestos, pagos combinados, cambio, crédito, ventas en espera, cotizaciones, reimpresión.
- **Devoluciones y anulaciones:** totales y parciales, reintegro, reposición, producto dañado, límites acumulados, autorización.
- **Cuentas por cobrar y pagar:** abonos, distribución, vencimientos, anticipos, saldos a favor, estados de cuenta, recibos.
- **Gastos:** categorías, adjuntos, sucursal, pago desde caja sin duplicar movimientos.
- **Dashboard y reportes:** todos los de la documentación.
- **Importaciones y exportaciones:** columnas, formatos, duplicados, vista previa, errores por fila, archivos grandes, permisos.
- **Notificaciones:** originadas por eventos reales, preferencias, sin duplicados.
- **Plataforma:** panel global, empresas, planes, características, límites, suscripciones, prueba, gracia, vencimiento, cambio de plan, cancelación, pagos manuales, soporte temporal.
- **API:** autenticación, permisos, límites, versionado, errores uniformes y OpenAPI que coincida con el comportamiento real.

---

## 7. BLOQUE 3 — INTEGRIDAD DE DINERO E INVENTARIO

Este bloque no admite tolerancias sin explicación.

### 7.1. Invariantes

Crea un comando de conciliación de solo lectura, ejecutable por empresa, que compruebe como mínimo:

1. Existencia de cada saldo igual a la suma de sus movimientos.
2. Ninguna existencia negativa.
3. Costo promedio reproducible a partir del historial.
4. Valor del inventario explicable por entradas, salidas y ajustes de valoración.
5. Total de cada documento igual a líneas, descuentos e impuestos según las reglas de redondeo.
6. Pagos más saldo pendiente igual al total, considerando cambio, anticipos y devoluciones.
7. Efectivo esperado de cada turno igual a apertura más entradas menos salidas.
8. Cada saldo por cobrar o pagar igual a su monto original menos aplicaciones y ajustes.
9. Ningún movimiento duplicado para el mismo origen, cuenta y sentido.
10. Cantidad devuelta nunca mayor que la vendida o comprada.
11. Numeración única por empresa, sucursal y tipo.
12. Ningún registro relacionado con datos de otra empresa.

El comando informa diferencias y nunca las corrige en silencio. Prueba que detecta una inconsistencia provocada en la base de pruebas.

### 7.2. Simulación intensiva

En la base de pruebas, genera secuencias aleatorias con semilla registrada que mezclen compras, ventas, devoluciones, anulaciones, transferencias, ajustes, abonos y cierres. Ejecuta los invariantes después de cada secuencia. Todo fallo debe poder reproducirse con su semilla.

### 7.3. Casos de cálculo

Prueba cantidades fraccionarias, precios con 4 decimales, impuestos incluidos y excluidos, ventas exentas, descuentos por línea y totales, redondeos acumulados, valores cero y cambios de tasa que no alteren documentos anteriores. Los resultados esperados se calculan a mano o de forma independiente, nunca copiando la fórmula del código.

---

## 8. BLOQUE 4 — CASOS CRÍTICOS Y CONCURRENCIA

Cada caso comprueba el estado final de la base de datos:

- CR1: dos usuarios venden a la vez la última unidad.
- CR2: falla una operación en una venta de varios productos.
- CR3: llega una solicitud de pago duplicada.
- CR4: un usuario intenta ver datos de otra empresa.
- CR5: un cajero intenta anular sin autorización.
- CR6: una devolución supera lo disponible para devolver.
- CR7: una compra se recibe parcialmente.
- CR8: una suscripción vence durante una sesión activa.
- CR9: una importación tiene registros inválidos.
- CR10: una sucursal intenta transferir más de lo que tiene.

Además:

- La concurrencia se prueba con procesos y conexiones MySQL independientes y realmente simultáneos, no con llamadas en secuencia.
- Repite cada prueba concurrente al menos 100 veces y registra los resultados.
- Prueba doble clic, recarga, reenvío, dos pestañas, misma clave de idempotencia con datos distintos, interbloqueos y reintentos.
- Interrumpe trabajos en cola e importaciones a la mitad y comprueba que pueden recuperarse sin duplicar.
- Prueba cierre de caja mientras se vende, conteo físico mientras hay movimientos y cambio de precio durante una venta.

---

## 9. BLOQUE 5 — AISLAMIENTO MULTIEMPRESA

1. Usa dos empresas con datos parecidos y varios roles y sucursales en cada una.
2. Prueba todas las rutas con identificadores ajenos: consultar, crear con referencias ajenas, modificar, eliminar, buscar, importar, exportar, imprimir y descargar.
3. Cubre también API, archivos, caché, colas, tareas programadas, notificaciones, correos, reportes, autocompletado y mensajes de error.
4. Intenta cambiar de empresa mediante parámetros, cuerpo, cabeceras, cookies y tokens.
5. Un recurso ajeno responde igual que uno inexistente.
6. Comprueba que el contexto se limpia entre trabajos de un mismo proceso.
7. La CI debe fallar si aparece una ruta sin cobertura de aislamiento o una tabla de empresa sin sus restricciones. Demuestra que falla provocándolo.

Cualquier fuga es crítica y detiene todo lo demás hasta corregirla.

---

## 10. BLOQUE 6 — SEGURIDAD Y ENDURECIMIENTO

Usa OWASP ASVS nivel 2 como lista de verificación y OWASP Top 10 como repaso. No declares una certificación.

Revisa y prueba:

- Autenticación, enumeración, fuerza bruta, tokens de un solo uso y expiración.
- Sesiones: rotación, cierre remoto, cookies Secure, HttpOnly y SameSite.
- MFA TOTP obligatorio para administradores de la plataforma, con códigos de recuperación.
- Autorización en el servidor por acción, sucursal y plan; escalamiento horizontal y vertical.
- SQL injection, incluidos orden, filtros y reportes.
- XSS en vistas, JavaScript, PDF, correos y archivos; política de contenido sin scripts en línea.
- CSRF, asignación masiva, redirecciones abiertas y SSRF.
- Subida de archivos: tipo real, tamaño, recodificación, nombres, ruta y acceso autorizado.
- Inyección de fórmulas en CSV y XLSX.
- Webhooks: firma sobre el cuerpo original, comparación segura, idempotencia y eventos fuera de orden.
- Cabeceras de seguridad, HTTPS y HSTS en producción.
- Auditoría inmutable mediante privilegios reales de MySQL, probada con el usuario de la aplicación.
- Usuarios de base de datos con privilegios mínimos.
- Registros sin contraseñas, tokens ni datos sensibles.
- Dependencias con composer audit y npm audit; búsqueda de secretos en todo el historial de Git.
- Versión de PHP del servidor con los parches de seguridad vigentes; en distribuciones Linux revisa la versión del paquete, no solo php -v.
- Configuración de producción: APP_DEBUG=false, errores sin detalles internos y archivos sensibles inaccesibles.

Entrega un informe de seguridad. Aclara que no sustituye una revisión independiente y deja preparado el alcance para contratarla.

---

## 11. BLOQUE 7 — BASE DE DATOS

- Migraciones desde cero, rollback donde sea seguro y actualización desde la versión anterior con datos.
- Claves foráneas, unicidad, restricciones CHECK y reglas de borrado.
- Escalas DECIMAL según config/business.php.
- Índices justificados con EXPLAIN en las consultas más usadas.
- Detección de consultas N+1 y paginación en el servidor.
- Duración de transacciones y orden de bloqueos.
- Diccionario de datos y diagrama entidad-relación actualizados desde el esquema real.
- Estrategia de migración sin pérdida de datos y plan de reversión para cada versión.

---

## 12. BLOQUE 8 — RENDIMIENTO Y ESCALABILIDAD

El volumen objetivo es el pendiente P9. Pídemelo. Si no lo tengo, propón un escenario, márcalo como supuesto y, como punto de partida, usa: 50 empresas, 20 000 productos en la empresa más grande, 500 000 líneas de venta y 10 cajas simultáneas.

- Genera esos datos solo en un entorno de pruebas identificado.
- Mide antes y después de optimizar y registra el equipo utilizado.
- Metas propuestas: percentil 95 de confirmación de venta menor de 1 s, búsqueda del POS menor de 300 ms en el servidor y pantallas habituales menores de 1,5 s.
- Procesa en colas las exportaciones, importaciones y documentos pesados.
- Usa caché solo donde aporte valor, separada por empresa y con invalidación probada.
- Prueba carga sostenida y picos, y verifica los invariantes al terminar.

No presentes mediciones locales como garantía de producción.

---

## 13. BLOQUE 9 — EXPERIENCIA VISUAL DE PRIMER NIVEL

Aquí el producto debe causar admiración, pero la belleza nunca sustituye a la función.

### 13.1. Sistema de diseño

- Tokens únicos de color, tipografía, espaciado, bordes y estados, a partir de resources/scss/_tokens.scss.
- Componentes reutilizables para botones, campos, tablas, tarjetas, filtros, modales, avisos, insignias y estados vacíos.
- Una página interna de referencia de componentes, disponible solo en desarrollo.
- Identidad propia, sobria y moderna, que no parezca una plantilla. Sin emojis como iconos.

### 13.2. Calidad en cada pantalla

- Jerarquía clara y una sola acción principal.
- Estados de carga, vacío, sin resultados, error, sin permiso, límite de plan y éxito.
- Mensajes en español claro que digan qué pasó y cómo resolverlo.
- Confirmación en acciones delicadas, con las consecuencias explicadas.
- Formularios que conserven los datos al fallar y marquen el campo exacto.
- Tablas con búsqueda, filtros, orden, paginación y totales correctos.
- Formatos consistentes de moneda, cantidad, fecha y hora de la empresa.
- Páginas propias para 403, 404, 419, 429, 500 y mantenimiento.

### 13.3. POS excepcional

- Pantalla independiente, utilizable de principio a fin sin ratón.
- Atajos visibles, foco predecible y lectura continua de códigos.
- Totales y cambio grandes y legibles.
- Protección contra doble cobro.
- Recuperación clara ante errores o pérdida de conexión, sin mostrar como hecha una venta no confirmada.

### 13.4. Dashboard y sitio público

- Dashboard que responda de un vistazo cómo va el negocio, con comparación de períodos y datos reales.
- No presentes ventas como utilidad.
- Sitio público con características, planes leídos de la configuración, registro, preguntas frecuentes y enlaces legales. Sin testimonios, cifras ni clientes inventados.
- Guía de primeros pasos para una empresa nueva.

### 13.5. Verificación

- Revisa todas las pantallas en el navegador a 360, 768, 1366 y 1920 px de ancho.
- Guarda capturas antes y después de las pantallas principales, usando solo datos de demostración identificados.
- Comprueba navegación por teclado, contraste, etiquetas, foco y lectura de errores, con meta WCAG 2.1 AA.
- Prueba Chrome, Edge, Firefox y Safari cuando estén disponibles. Lo que no puedas probar queda SIN VERIFICAR.

---

## 14. BLOQUE 10 — DOCUMENTOS, IMPRESIÓN Y REPORTES

- Comprobantes, cotizaciones, órdenes de compra, recibos, estados de cuenta y reportes.
- PDF, impresión convencional y térmica de 58 y 80 mm.
- Prueba textos largos, tildes, muchas líneas, saltos de página, logotipos y totales grandes.
- La impresión en equipos físicos queda SIN VERIFICAR hasta que yo la pruebe. Prepárame una lista de comprobación.
- Todo comprobante interno indica claramente que no es un documento fiscal.
- Cada indicador tiene fórmula documentada y una prueba con datos calculados de forma independiente.
- Los reportes, el dashboard, las exportaciones y los documentos de origen deben coincidir.
- Verifica límites de día, mes y año en la zona horaria de la empresa.

---

## 15. BLOQUE 11 — INTEGRACIONES EXTERNAS

### 15.1. Correo y colas

Prueba con un servidor de pruebas: plantillas, reintentos, fallos, trabajos fallidos y ausencia de duplicados. El proveedor real depende de P7.

### 15.2. Pagos de suscripción (Wompi El Salvador)

- Consulta primero la documentación oficial vigente de wompi.sv y no la confundas con la de otros países.
- Verifica firma, idempotencia, conciliación y estados.
- Nunca actives una suscripción solo por una redirección del navegador.
- Sin contrato, ambiente de pruebas y credenciales, permanece apagado y funciona el pago manual autorizado y auditado.

### 15.3. DTE

- Consulta la normativa, los manuales, los esquemas y los catálogos oficiales vigentes del Ministerio de Hacienda, e indica la fecha de consulta.
- Hay una Normativa DTE 2.0. Confirma en fuente oficial sus fechas de obligatoriedad: cualquier integración debe usar la versión vigente.
- No inventes endpoints, certificados, sellos ni respuestas.
- Permanece apagado hasta validar con documentación oficial, ambiente de pruebas, certificado y autorización.
- Explica claramente si un negocio obligado a emitir DTE puede usar el sistema como único facturador. Si no puede, el sitio, los manuales y las pantallas no deben sugerirlo.

---

## 16. BLOQUE 12 — RESPALDOS Y RECUPERACIÓN

1. Scripts de backup, restore y verify-backup.
2. Cifrado, copia fuera del servidor, retención configurable y registro de resultados.
3. Respaldo de base de datos y archivos, y recuperación a un momento concreto mediante registros binarios.
4. Las claves de cifrado se guardan separadas de los respaldos y su recuperación está documentada.
5. Restauración completa en un entorno separado, cronometrada.
6. Después de restaurar: conciliación, pruebas de humo y verificación de archivos.
7. Prueba un respaldo dañado y confirma que se detecta.
8. Procedimiento para recuperar una sola empresa sin tocar a las demás, probado.
9. Alerta cuando un respaldo falla o deja de ejecutarse.

Metas propuestas por validar: perder como máximo 15 minutos de datos y restaurar en 4 horas.

Un archivo generado no es un respaldo válido hasta que se ha restaurado.

---

## 17. BLOQUE 13 — CALIDAD Y PRUEBAS FINALES

- Pruebas unitarias, de integración, funcionales, de aislamiento, concurrencia, integridad, seguridad y regresión.
- Pruebas de extremo a extremo en navegador real para estos recorridos:
  1. Registrar empresa, configurar sucursal e invitar a un cajero.
  2. Crear productos, comprar, recibir y comprobar inventario y deuda.
  3. Abrir caja, vender con pago combinado y a crédito, abonar, devolver y cerrar caja.
  4. Transferir entre sucursales y hacer un conteo físico.
  5. Alcanzar un límite del plan, cambiar de plan, vencer y reactivar.
  6. Recuperar una contraseña y retirar el acceso a un usuario.
- Mide la cobertura. Exige cobertura de ramas relevantes en dinero, inventario, permisos y aislamiento; no persigas un porcentaje con pruebas vacías.
- Comprueba que las pruebas críticas fallan al romper a propósito, de forma temporal, la regla que protegen.
- Ejecuta la suite completa varias veces en orden aleatorio y elimina pruebas inestables corrigiendo su causa.
- Pint, Larastan, composer validate, composer audit, npm audit y compilación sin errores.
- CI sobre Linux con MySQL 8.4, Redis, PHP 8.3 y 8.4.

---

## 18. BLOQUE 14 — PRODUCCIÓN Y OPERACIÓN

Prepara todo para un VPS Linux. El servidor, el dominio y el correo dependen de P7 y P8.

- Servidor web, PHP-FPM, MySQL 8.4, Redis, workers supervisados y tareas programadas.
- TLS, cortafuegos, usuarios sin privilegios, permisos de archivos y secretos fuera del repositorio.
- Plantilla de variables de producción sin valores reales.
- Despliegue repetible, migraciones seguras, verificación de salud y reversión.
- Registros con rotación, monitoreo, alertas de errores, disco, colas, certificados y respaldos.
- Entorno de ensayo idéntico en lo posible a producción.
- Ensaya el despliegue y la reversión en un entorno limpio. Si no hay entorno disponible, márcalo SIN VERIFICAR.
- Manual de incidentes: caída, fuga de datos, base dañada, respaldo fallido, cola detenida y credencial comprometida.

---

## 19. BLOQUE 15 — DOCUMENTACIÓN Y ENTREGA

**Técnica:** arquitectura, estructura, instalación en Windows y Linux, configuración, variables, base de datos, migraciones, API, seguridad, pruebas, respaldos, despliegue, actualizaciones y solución de problemas.

**De usuario:** manual por función, guía por rol (propietario, administrador, cajero, inventario, contador), primeros pasos, preguntas frecuentes y manual del panel de plataforma.

**Comercial:** descripción, características reales, planes y límites configurados.

**Legal:** borradores de términos de uso, privacidad, suscripción y cancelación, marcados "PENDIENTE DE REVISIÓN LEGAL". Considera la Ley para la Protección de Datos Personales de El Salvador y sus reformas vigentes. No afirmes cumplimiento sin revisión de un abogado. Las reglas de impuestos, retención y percepción requieren validación de un contador.

Verifica la documentación siguiéndola desde un entorno limpio, sin usar conocimiento que no esté escrito.

---

## 20. BLOQUE 16 — AUDITORÍA FINAL INDEPENDIENTE

Cuando todo parezca terminado:

1. Haz una revisión nueva desde cero, como si el sistema lo hubiera escrito otro equipo. Si tu herramienta permite un agente revisor separado y yo lo autorizo, úsalo.
2. Instala desde una copia limpia del repositorio.
3. Ejecuta toda la suite, la conciliación, la restauración y los recorridos principales.
4. Recorre cada pantalla con cada rol.
5. Revisa de nuevo la matriz completa y confirma que cada VERIFICADO tiene evidencia vigente.
6. Todo cambio posterior obliga a repetir las pruebas afectadas y la suite completa.

---

## 21. CRITERIOS DE ACEPTACIÓN FINAL

La Fase 3 solo se aprueba si:

1. Los 24 criterios de la Fase 2 siguen verificados.
2. Los criterios de la sección 40 del documento original están verificados.
3. CR1 a CR10 pasan sobre MySQL 8.4.
4. No hay fugas entre empresas en ninguna superficie probada.
5. Los invariantes de dinero e inventario no presentan diferencias.
6. Cero hallazgos críticos o altos abiertos.
7. Cada hallazgo medio o bajo abierto está documentado con impacto y alternativa.
8. La CI pasa en PHP 8.3 y 8.4.
9. La instalación desde cero funciona siguiendo la documentación.
10. Un respaldo se restauró y verificó en un entorno separado.
11. El despliegue y la reversión se ensayaron.
12. Las pantallas principales se revisaron en todos los tamaños indicados.
13. El rendimiento se midió contra metas definidas.
14. La documentación coincide con lo implementado.
15. Las integraciones pendientes están apagadas de forma segura y documentadas.

Si un criterio no puede comprobarse, el resultado no es APROBADO.

---

## 22. INFORME FINAL

Entrega docs/fase-3/INFORME-FINAL.md con:

1. Veredicto: APROBADO, APROBADO CON DEPENDENCIAS EXTERNAS o NO APROBADO, con sus razones. El segundo solo se permite si lo no comprobado depende exclusivamente de terceros, está apagado y no es necesario para operar lo que se va a entregar. Indica para qué uso NO está listo.
2. Resumen en lenguaje sencillo para el dueño del producto.
3. Matriz de aceptación completa.
4. Hallazgos encontrados, corregidos y pendientes, por severidad.
5. Pruebas ejecutadas con comandos, cantidades, fallos y fechas.
6. Resultados de conciliación, concurrencia, seguridad, rendimiento y restauración.
7. Capturas principales.
8. Dependencias externas, quién debe resolverlas y pasos exactos.
9. Lista de comprobación antes de aceptar al primer cliente.
10. Cómo instalar, probar, desplegar, respaldar y restaurar.

---

## 23. PRIMERA INSTRUCCIÓN

Comienza exclusivamente con el Bloque 0.

Antes de modificar código, preséntame:

- El estado real del repositorio.
- El resultado de los 24 criterios de la Fase 2, con evidencia.
- Lo que falta, ordenado por dependencias.
- Lo que necesitas de mí.
- El plan de ejecución.

Después continúa sin esperar instrucciones innecesarias: completa lo que falte de la Fase 2 y, solo cuando la puerta esté superada, ejecuta la Fase 3.

No busques decir que terminaste. Busca que, cuando lo digas, sea verdad y puedas demostrarlo.
