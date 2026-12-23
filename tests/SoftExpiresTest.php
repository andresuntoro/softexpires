<?php

namespace AndreSuntoro\Database\Eloquent\Tests;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class SoftExpiresTest extends TestCase
{
    const PAST = '2021-01-01 11:00:00';
    const NOW = '2021-01-01 12:00:00';
    const FUTURE = '2021-01-01 13:00:00';

    protected function setUp(): void
    {
        Carbon::setTestNow(self::NOW);

        $db = new Capsule;
        $db->addConnection($this->connectionConfig());
        $db->setAsGlobal();
        $db->bootEloquent();

        $db->schema()->dropIfExists('transactions');
        $db->schema()->dropIfExists('custom_transactions');

        $db->schema()->create('transactions', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->dateTime('expired_at')->nullable();
            $table->softDeletes();
        });
        $db->schema()->create('custom_transactions', function ($table) {
            $table->increments('id');
            $table->dateTime('my_expired_at')->nullable();
        });

        Capsule::table('transactions')->insert([
            ['id' => 1, 'user_id' => 1, 'expired_at' => self::PAST],
            ['id' => 2, 'user_id' => 1, 'expired_at' => self::FUTURE],
            ['id' => 3, 'user_id' => 1, 'expired_at' => null],
            ['id' => 4, 'user_id' => 2, 'expired_at' => self::PAST],
            ['id' => 5, 'user_id' => 2, 'expired_at' => null],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    /**
     * Uses in-memory SQLite unless TEST_DB_HOST is set. The tests drop and
     * recreate their tables, so only point this at a disposable database.
     */
    private function connectionConfig()
    {
        if (! getenv('TEST_DB_HOST')) {
            return ['driver' => 'sqlite', 'database' => ':memory:'];
        }

        return [
            'driver' => 'mysql',
            'host' => getenv('TEST_DB_HOST'),
            'port' => getenv('TEST_DB_PORT') ?: 3306,
            'database' => 'softexpires_test',
            'username' => getenv('TEST_DB_USERNAME') ?: 'root',
            'password' => getenv('TEST_DB_PASSWORD') ?: '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ];
    }

    private function ids($query)
    {
        return $query->orderBy('id')->pluck('id')->all();
    }

    private function expiredAt($id)
    {
        return Capsule::table('transactions')->where('id', $id)->value('expired_at');
    }

    public function testNewModelExpiresAfterDefaultDuration()
    {
        $this->assertSame('2021-01-01 12:05:00', $this->expiredAt(Transaction::create(['user_id' => 1])->id));
    }

    public function testCustomColumnAndDuration()
    {
        CustomTransaction::create();

        $this->assertSame('2021-01-01 12:10:00', Capsule::table('custom_transactions')->value('my_expired_at'));

        Carbon::setTestNow(self::FUTURE);
        $this->assertSame(0, CustomTransaction::count());
        $this->assertSame(1, CustomTransaction::onlyExpired()->count());
    }

    public function testExpiredRowsAreHiddenByDefault()
    {
        $this->assertSame([2, 3, 5], $this->ids(Transaction::query()));
        $this->assertSame([2, 3], $this->ids(Transaction::where('user_id', 1)));
    }

    public function testWithExpired()
    {
        $this->assertSame([1, 2, 3, 4, 5], $this->ids(Transaction::withExpired()));
        $this->assertSame([2, 3, 5], $this->ids(Transaction::withExpired(false)));
    }

    public function testOnlyExpired()
    {
        $this->assertSame([1, 4], $this->ids(Transaction::onlyExpired()));
        $this->assertSame([1], $this->ids(Transaction::where('user_id', 1)->onlyExpired()));
    }

    public function testWithoutExpiredKeepsOtherConditions()
    {
        $this->assertSame([2, 3], $this->ids(Transaction::where('user_id', 1)->withoutExpired()));
    }

    public function testResetOnModelOnlyAffectsThatRow()
    {
        $transaction = Transaction::withExpired()->find(1);

        $transaction->reset();

        $this->assertNull($transaction->expired_at);
        $this->assertNull($this->expiredAt(1));
        $this->assertSame(self::FUTURE, $this->expiredAt(2));
        $this->assertSame(self::PAST, $this->expiredAt(4));
    }

    public function testResetOnModelWithDate()
    {
        Transaction::withExpired()->find(1)->reset(self::FUTURE);

        $this->assertSame(self::FUTURE, $this->expiredAt(1));
        $this->assertSame(self::PAST, $this->expiredAt(4));
    }

    public function testResetOnQueryAffectsMatchingRows()
    {
        Transaction::where('user_id', 1)->reset();

        $this->assertNull($this->expiredAt(1));
        $this->assertNull($this->expiredAt(2));
        $this->assertSame(self::PAST, $this->expiredAt(4));
    }

    public function testWorksTogetherWithSoftDeletes()
    {
        SoftDeletingTransaction::find(2)->delete();

        $this->assertSame([3, 5], $this->ids(SoftDeletingTransaction::query()));
        $this->assertSame([3], $this->ids(SoftDeletingTransaction::where('user_id', 1)));
        $this->assertSame([3, 5], $this->ids(SoftDeletingTransaction::withoutExpired()));
        $this->assertSame([1, 3, 4, 5], $this->ids(SoftDeletingTransaction::withExpired()));
        $this->assertSame([2, 3, 5], $this->ids(SoftDeletingTransaction::withTrashed()));

        SoftDeletingTransaction::withExpired()->find(1)->reset();

        $this->assertSame([1, 3, 5], $this->ids(SoftDeletingTransaction::query()));
        $this->assertSame(self::PAST, $this->expiredAt(4));
    }
}
