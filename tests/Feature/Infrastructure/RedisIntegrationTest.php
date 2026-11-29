<?php

namespace Tests\Feature\Infrastructure;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Pruebas contra un Redis real (caché, bloqueos y colas). Obligatorias en CI
 * (`php artisan test --group=redis`). En Windows no hay Redis oficial
 * (ADR 0003): phpunit.xml excluye el grupo y la verificación local queda
 * registrada como SIN VERIFICAR, no como aprobada.
 */
#[Group('redis')]
class RedisIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'redis', 'queue.default' => 'redis']);
        Redis::connection()->ping();
    }

    public function test_cache_values_are_isolated_by_company_prefixed_keys(): void
    {
        Cache::store('redis')->put('company:1:summary', 'A', 60);
        Cache::store('redis')->put('company:2:summary', 'B', 60);

        $this->assertSame('A', Cache::store('redis')->get('company:1:summary'));
        $this->assertSame('B', Cache::store('redis')->get('company:2:summary'));

        Cache::store('redis')->forget('company:1:summary');
        $this->assertNull(Cache::store('redis')->get('company:1:summary'));
        $this->assertSame('B', Cache::store('redis')->get('company:2:summary'));
        Cache::store('redis')->forget('company:2:summary');
    }

    public function test_atomic_locks_are_exclusive(): void
    {
        $first = Cache::lock('company:1:sequence:sale', 10);
        $second = Cache::lock('company:1:sequence:sale', 10);

        $this->assertTrue($first->get());
        $this->assertFalse($second->get());
        $first->release();
        $this->assertTrue($second->get());
        $second->release();
    }

    public function test_jobs_round_trip_through_the_redis_queue(): void
    {
        $queue = 'ci-'.bin2hex(random_bytes(4));
        // El script Lua de reserva de Laravel incrementa "attempts": la carga debe traerlo.
        Queue::connection('redis')->pushRaw('{"uuid":"probe","job":"probe","attempts":0,"data":{"company_id":7}}', $queue);

        $this->assertSame(1, Queue::connection('redis')->size($queue));
        $job = Queue::connection('redis')->pop($queue);
        $this->assertNotNull($job);
        $this->assertSame(['company_id' => 7], json_decode($job->getRawBody(), true)['data']);
        $job->delete();
        $this->assertSame(0, Queue::connection('redis')->size($queue));
    }
}
