# ADR 0006 — Respaldos y recuperación

- Estado: aceptada
- Fecha: 30-11-2026

## Decisión

| Tema | Decisión | Motivo |
|------|----------|--------|
| Volcado | `mysqldump` lógico, determinista (una fila por línea, orden por clave primaria) | Permite comparar origen y restauración por huella exacta de cada tabla |
| Sin `DROP TABLE` | El volcado no puede destruir tablas | Importar por error sobre una base con datos falla |
| Cifrado | secretstream de libsodium, clave en archivo separado | Autenticado; detecta alteración, truncamiento e intercambio de partes |
| Historial | Archivos junto a los respaldos, no en la base | Sobrevive a la pérdida de la base |
| Interfaz | Solo consola | Elimina la posibilidad de descarga entre empresas |
| Restauración | Solo a otra base `_restore`, con identidad comprobada | No existe un camino que escriba en la base de la aplicación |
| Simulacro | Instancia MySQL temporal propia | Prueba real sin tocar la original ni crear bases en su servidor |
| Retención | Desactivada por defecto | Eliminar exige una decisión explícita |

## Alternativas descartadas

- Paquete de respaldos de terceros: no compara el contenido restaurado ni protege el destino como se exige.
- Copia física (XtraBackup, clone): más rápida, pero no disponible en Windows o necesita más privilegios. Conviene reevaluarla si la base crece a decenas de GB.

## Limitaciones

- Recupera hasta el último respaldo. La recuperación a un momento exacto con registros binarios está pendiente.
- No hay restauración de una sola empresa: se restaura todo en otra base y se extrae lo necesario a mano.
- Base y archivos se capturan uno después del otro, no en el mismo instante.
- Una sola clave activa: para cambiarla hay que conservar la anterior mientras existan respaldos suyos.
