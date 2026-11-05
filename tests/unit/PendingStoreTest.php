<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use TearoomOne\DoubleOptIn\PendingStore;
use TearoomOne\DoubleOptIn\Signup;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class PendingStoreTest extends TestCase
{
    protected function store(): PendingStore
    {
        return new PendingStore($this->tempDir . '/pending');
    }

    public function testStoresAndFindsASignupByToken(): void
    {
        $store = $this->store();
        $token = $store->create(new Signup('ada@example.org', ['news'], ['firstname' => 'Ada'], 'de', '/de', time()));

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);

        $signup = $store->find($token);
        $this->assertSame('ada@example.org', $signup->email);
        $this->assertSame(['news'], $signup->lists);
        $this->assertSame(['firstname' => 'Ada'], $signup->fields);
        $this->assertSame('de', $signup->language);
    }

    public function testTheRawTokenIsNotStored(): void
    {
        $store = $this->store();
        $token = $store->create(new Signup('ada@example.org', createdAt: time()));
        $files = $store->files();

        $this->assertCount(1, $files);
        $this->assertStringNotContainsString($token, basename($files[0]));
        $this->assertStringNotContainsString($token, file_get_contents($files[0]));
    }

    public function testTheFolderIsGuarded(): void
    {
        $store = $this->store();
        $store->create(new Signup('ada@example.org', createdAt: time()));

        $this->assertFileExists($store->root() . '/.htaccess');
        $this->assertFileExists($store->root() . '/.gitignore');
    }

    public function testDeleteMakesTheTokenUnusable(): void
    {
        $store = $this->store();
        $token = $store->create(new Signup('ada@example.org', createdAt: time()));
        $store->delete($token);

        $this->assertNull($store->find($token));
    }

    public function testRejectsMalformedTokens(): void
    {
        $store = $this->store();
        $store->create(new Signup('ada@example.org', createdAt: time()));

        $this->assertNull($store->find('../../etc/passwd'));
        $this->assertNull($store->find(str_repeat('a', 64)));
        $this->assertNull($store->find(''));
    }

    public function testCleanupDeletesOnlyExpiredEntries(): void
    {
        $store = $this->store();
        $old   = $store->create(new Signup('old@example.org', createdAt: time() - 8 * 86400));
        $new   = $store->create(new Signup('new@example.org', createdAt: time() - 86400));

        $this->assertSame(1, $store->cleanup(7 * 86400));
        $this->assertNull($store->find($old));
        $this->assertNotNull($store->find($new));
    }

    public function testFindsTheNewestEntryByEmailIgnoringCase(): void
    {
        $store = $this->store();
        $store->create(new Signup('ada@example.org', ['news'], createdAt: time() - 100));
        $store->create(new Signup('Ada@Example.org', ['events'], createdAt: time()));
        $store->create(new Signup('bob@example.org', createdAt: time()));

        [, $signup] = $store->findByEmail('ADA@example.org');
        $this->assertSame(['events'], $signup->lists);
        $this->assertNull($store->findByEmail('eve@example.org'));
    }
}
