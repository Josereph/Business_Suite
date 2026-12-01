<?php

namespace Tests\Unit;

use App\Core\Money\Dec;
use App\Core\Money\LineCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Casos de cálculo (prompt Fase 3 §7.3). Los resultados esperados se
 * calcularon a mano, no con la fórmula del código.
 */
class MoneyTest extends TestCase
{
    /** @return array<string, array{string, string, string, string, bool, array{base: string, tax: string, total: string}}> */
    public static function lines(): array
    {
        return [
            // 3 × 1.13 = 3.39 con IVA incluido → base 3.39 / 1.13 = 3.00, IVA 0.39.
            'IVA incluido exacto' => ['3', '1.1300', '0', '0.13', true, ['base' => '3.00', 'tax' => '0.39', 'total' => '3.39']],
            // 2.5 × 1.9999 = 4.99975 → 5.00; IVA 13 % = 0.65; total 5.65.
            'IVA excluido con fracción y 4 decimales' => ['2.5', '1.9999', '0', '0.13', false, ['base' => '5.00', 'tax' => '0.65', 'total' => '5.65']],
            // 1 × 10.00 incluido → base 10 / 1.13 = 8.849557… → 8.85; IVA 1.15.
            'IVA incluido con redondeo' => ['1', '10', '0', '0.13', true, ['base' => '8.85', 'tax' => '1.15', 'total' => '10.00']],
            // 4 × 2.50 = 10.00 − descuento 1.00 = 9.00 excluido → IVA 1.17, total 10.17.
            'descuento por línea' => ['4', '2.50', '1.00', '0.13', false, ['base' => '9.00', 'tax' => '1.17', 'total' => '10.17']],
            // Exento: sin impuesto.
            'venta exenta' => ['3', '4.25', '0', '0', true, ['base' => '12.75', 'tax' => '0.00', 'total' => '12.75']],
            // Precio cero (obsequio).
            'valor cero' => ['1', '0', '0', '0.13', false, ['base' => '0.00', 'tax' => '0.00', 'total' => '0.00']],
            // 0.333 kg × 3.00 = 0.999 → 1.00; IVA excluido 0.13.
            'cantidad fraccionaria' => ['0.333', '3', '0', '0.13', false, ['base' => '1.00', 'tax' => '0.13', 'total' => '1.13']],
        ];
    }

    /** @param array{base: string, tax: string, total: string} $expected */
    #[DataProvider('lines')]
    public function test_line_calculation(string $qty, string $price, string $discount, string $rate, bool $included, array $expected): void
    {
        $line = LineCalculator::compute($qty, $price, $discount, $rate, $included);

        $this->assertSame($expected['base'], $line['base']);
        $this->assertSame($expected['tax'], $line['tax']);
        $this->assertSame($expected['total'], $line['total']);
    }

    public function test_discount_cannot_exceed_the_line(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LineCalculator::compute('1', '5.00', '5.01', '0.13', true);
    }

    public function test_quantity_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LineCalculator::compute('0', '5.00', '0', '0.13', true);
    }

    public function test_weighted_average_cost(): void
    {
        // (10 × 2 + 5 × 3.5) / 15 = 37.5 / 15 = 2.5
        $this->assertSame('2.500000', Dec::weightedAverage('10', '2', '5', '3.5'));
        // Sin existencia previa: el costo de la entrada.
        $this->assertSame('4.123456', Dec::weightedAverage('0', '0', '3', '4.123456'));
        // (3 × 0.333333 + 1 × 1) / 4 = 1.999999 / 4 = 0.49999975 → 0.500000 (6 decimales, mitad hacia arriba)
        $this->assertSame('0.500000', Dec::weightedAverage('3', '0.333333', '1', '1'));
        // (7 × 1.10 + 3 × 1.25) / 10 = (7.70 + 3.75) / 10 = 1.145
        $this->assertSame('1.145000', Dec::weightedAverage('7', '1.10', '3', '1.25'));
    }

    public function test_parse_rejects_invalid_input_and_never_uses_floats(): void
    {
        $this->assertNull(Dec::parse('abc', 2));
        $this->assertNull(Dec::parse('1e5', 2));
        $this->assertNull(Dec::parse(1.5, 2));
        $this->assertSame('1234.57', Dec::parse('1,234.567', 2));
        $this->assertSame('0.1000000000', Dec::round(Dec::of('0.1'), 10)); // sin error binario: 0.1 exacto
        $this->assertSame('12,345,678,901,234.57', Dec::format('12345678901234.565'));
    }
}
