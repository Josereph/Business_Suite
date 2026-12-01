# Fórmulas de negocio

Importes y cantidades se calculan en decimal exacto (`App\Core\Money\Dec`), nunca con flotantes. Redondeo: mitad hacia arriba, por línea. Los totales del documento son la suma de sus líneas.

| Concepto | Fórmula | Prueba |
|----------|---------|--------|
| Línea con IVA incluido | total = cantidad × precio − descuento; base = total / (1 + tasa); IVA = total − base | `MoneyTest` |
| Línea sin IVA incluido | base = cantidad × precio − descuento; IVA = base × tasa; total = base + IVA | `MoneyTest` |
| Costo promedio | (Q × C + q × c) / (Q + q), 6 decimales | `MoneyTest`, `InventoryIntegrityTest` |
| Costo de compra | (base + parte del flete proporcional al valor) / cantidad | `InventoryIntegrityTest` |
| Devolución a proveedor | promedio = (Q × C − q × c) / (Q − q) | `SalesIntegrityTest` |
| Efectivo esperado | fondo + entradas − salidas en efectivo del turno | `SalesIntegrityTest` |
| Ventas netas | ventas completadas − devoluciones | `BusinessRulesTest` |
| Costo de ventas | costo de lo vendido − costo de lo devuelto en buen estado | `BusinessRulesTest` |
| Utilidad bruta | ventas netas sin IVA − costo de ventas. No descuenta gastos | `BusinessRulesTest` |
| Ticket promedio | ventas / número de ventas | — |

Pendiente de validar con un contador: retención y percepción de IVA (P5), y el tratamiento del flete (hoy entra al costo sin IVA).
