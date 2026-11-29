<?php

declare(strict_types=1);

use App\Domain\GiftVouchers\GiftVoucherService;
use App\Enums\GiftVoucherStatusEnum;
use App\Models\GiftVoucher;
use App\Models\GiftVoucherBatch;
use App\Models\GiftVoucherSetting;
use App\Models\Store;
use Database\Factories\UserFactory;

\test('only an administrator with branding can issue a voucher batch', function (): void {
    [$admin] = \createIsolatedUserWithWarehouse();
    $store = Store::factory()->create(['user_id' => $admin->getKey(), 'is_warehouse' => false]);
    $limited = UserFactory::new()->limited($store)->createOne();
    GiftVoucherSetting::factory()->create(['user_id' => $admin->getKey()]);

    $this->be($limited, 'users')->post('/gift-voucher-batches', [
        'quantity' => 6, 'amount' => '750.00',
    ])->assertRedirect('/dashboard');

    $this->be($admin, 'users')->post('/gift-voucher-batches', [
        'quantity' => 6, 'amount' => '750.00', 'expires_on' => '2026-12-31',
    ])->assertRedirect();

    \expect(GiftVoucher::query()->where('user_id', $admin->getKey())->count())->toBe(6);
});

\test('the web form rejects invalid quantities before issuing vouchers', function (int $quantity): void {
    [$admin] = \createIsolatedUserWithWarehouse();
    GiftVoucherSetting::factory()->create(['user_id' => $admin->getKey()]);

    $this->be($admin, 'users')->post('/gift-voucher-batches', ['quantity' => $quantity, 'amount' => '100.00'], $this->inertiaHeaders())
        ->assertSessionHasErrors('quantity');

    \expect(GiftVoucherBatch::query()->where('user_id', $admin->getKey())->count())->toBe(0);
})->with([0, 1, 4, 100, 102]);

\test('archiving a mixed batch invalidates active vouchers and retains redemption history', function (): void {
    [$admin] = \createIsolatedUserWithWarehouse();
    [$other] = \createIsolatedUserWithWarehouse();
    $store = Store::factory()->create(['user_id' => $admin->getKey(), 'is_warehouse' => false]);
    $limited = UserFactory::new()->limited($store)->createOne();
    $setting = GiftVoucherSetting::factory()->create(['user_id' => $admin->getKey()]);
    $service = new GiftVoucherService();
    $batch = $service->issue($admin, $setting, 3, '100.00', null);
    [$active, $redeemed, $reversed] = $batch->giftVouchers()->orderBy('id')->get()->all();
    $service->redeem($admin, $store, $redeemed);
    $service->redeem($admin, $store, $reversed);
    $service->reverseRedemption($admin, $reversed, 'Duplicate redemption');
    $url = '/gift-voucher-batches/' . $batch->getKey();

    $this->be($other, 'users')->post($url . '/archive')->assertNotFound();
    $this->be($limited, 'users')->post($url . '/archive')->assertRedirect('/dashboard');
    $this->be($limited, 'users')->post('/gift-vouchers/lookup', ['code' => $active->getCode()])->assertRedirect();
    $ticket = $this->get('/gift-vouchers/redeem', $this->inertiaHeaders())->json('props.lookup.ticket');
    \expect($ticket)->toBeString();

    $this->be($admin, 'users')->post($url . '/archive')->assertRedirect('/gift-vouchers');
    $archivedAt = $batch->refresh()->getArchivedAt();
    \expect($archivedAt)->not->toBeNull();
    $this->post($url . '/archive')->assertRedirect('/gift-vouchers');
    \expect($batch->refresh()->getArchivedAt()?->toJSON())->toBe($archivedAt?->toJSON())
        ->and($active->refresh()->getStoredStatus())->toBe(GiftVoucherStatusEnum::Voided)
        ->and($active->giftVoucherEvents()->count())->toBe(2)
        ->and($redeemed->refresh()->getStoredStatus())->toBe(GiftVoucherStatusEnum::Redeemed)
        ->and($redeemed->getRedeemedStoreId())->toBe($store->getKey());

    $this->get('/gift-vouchers', $this->inertiaHeaders())->assertJsonCount(0, 'props.batches');
    $this->get('/gift-vouchers?archived=1&search=' . $reversed->getCode(), $this->inertiaHeaders())
        ->assertJsonCount(1, 'props.batches')
        ->assertJsonPath('props.batches.0.counts.redeemed', 1)
        ->assertJsonCount(1, 'props.batches.0.vouchers')
        ->assertJsonPath('props.batches.0.vouchers.0.events.2.type', 'redemption_reversed')
        ->assertJsonPath('props.batches.0.vouchers.0.events.3.type', 'voided');
    $this->get($url . '/print')->assertNotFound();
    $this->get('/gift-vouchers/' . $active->getKey() . '/print')->assertNotFound();
    $this->post('/gift-vouchers/' . $redeemed->getKey() . '/reverse-redemption', ['reason' => 'Attempted reactivation'], $this->inertiaHeaders())
        ->assertSessionHasErrors('voucher');
    $this->be($limited, 'users')->post('/gift-vouchers/' . $active->getKey() . '/redeem', ['ticket' => $ticket], $this->inertiaHeaders())
        ->assertSessionHasErrors('code');
});
