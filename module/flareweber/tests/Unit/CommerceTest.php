<?php

namespace FlareWeber\Tests\Unit;

use FlareWeber\Commerce\CommerceSettings;
use FlareWeber\Commerce\InventorySync;
use FlareWeber\Mail\ShippingNotice;
use FlareWeber\Stripe\StripeAmount;
use FlareWeber\Support\Csv;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CommerceTest extends TestCase
{
    private static function zone(array $overrides = []): array
    {
        return $overrides + ['name' => 'Home', 'countries' => ['us', 'US', 'CA'], 'rates' => [['name' => 'Post', 'amount_cents' => '500', 'free_over_cents' => '']]];
    }

    public function testCleansShipping(): void
    {
        $clean = CommerceSettings::clean(['shipping' => ['enabled' => true, 'zones' => [self::zone()]], 'tax' => ['behavior' => 'odd']]);

        $this->assertSame(['US', 'CA'], $clean['shipping']['zones'][0]['countries']);
        $this->assertSame(500, $clean['shipping']['zones'][0]['rates'][0]['amount_cents']);
        $this->assertNull($clean['shipping']['zones'][0]['rates'][0]['free_over_cents']);
        $this->assertSame('exclusive', $clean['tax']['behavior']);
        $this->assertSame($clean, CommerceSettings::clean($clean));
        $this->assertSame(CommerceSettings::defaults(), CommerceSettings::read('junk'));
    }

    /** @return array<string, array{array<int, array<string, mixed>>}> */
    public static function badZones(): array
    {
        $rate = ['name' => 'Post', 'amount_cents' => 1];

        return [
            'none' => [[]],
            'country twice' => [[self::zone(), self::zone(['name' => 'Other'])]],
            'unsupported country' => [[self::zone(['countries' => ['CU']])]],
            'no rates' => [[self::zone(['rates' => []])]],
            'six rates' => [[self::zone(['rates' => array_fill(0, 6, $rate)])]],
            'negative' => [[self::zone(['rates' => [['amount_cents' => -1] + $rate]])]],
            'days' => [[self::zone(['rates' => [$rate + ['min_days' => 5, 'max_days' => 2]]])]],
        ];
    }

    #[DataProvider('badZones')]
    public function testRejectsBadShipping(array $zones): void
    {
        $this->expectException(InvalidArgumentException::class);
        CommerceSettings::clean(['shipping' => ['enabled' => true, 'zones' => $zones]]);
    }

    public function testStockMergeKeepsSalesAndLocalEdits(): void
    {
        $live = fn (?int $quantity, ?int $synced) => ['quantity' => $quantity, 'synced_quantity' => $synced];

        $this->assertSame(7, InventorySync::merge(10, $live(7, 10)));
        $this->assertSame(12, InventorySync::merge(15, $live(7, 10)));
        $this->assertSame(0, InventorySync::merge(1, $live(2, 10)));
        $this->assertNull(InventorySync::merge(null, $live(7, 10)));
        $this->assertNull(InventorySync::merge(10, null));
        $this->assertNull(InventorySync::merge(10, $live(7, null)));
        $this->assertNull(InventorySync::merge(10, $live(-1, 10)));
    }

    public function testStripeAmounts(): void
    {
        foreach ([['USD', 1250, 1250], ['jpy', 50000, 500], ['KWD', 1250, 12500], ['UGX', 1250, 1250], ['ISK', 1200, 1200]] as [$currency, $cents, $stripe]) {
            $this->assertSame($stripe, StripeAmount::to($cents, $currency), $currency);
            $this->assertSame($cents, StripeAmount::from($stripe, $currency), $currency);
        }
    }

    public function testCsvCellsCannotBecomeFormulas(): void
    {
        $this->assertSame("'=HYPERLINK(1)", Csv::cell('=HYPERLINK(1)'));
        $this->assertSame("'@x", Csv::cell('@x'));
        $this->assertSame('-5.20', Csv::cell('-5.20'));
        $this->assertSame('plain', Csv::cell('plain'));
        $this->assertSame('12.50', Csv::money(1250));
    }

    public function testShippingNoticeEscapesAndDropsBadLinks(): void
    {
        $mail = ShippingNotice::build('Shop <b>', [
            'id' => 9, 'customer_name' => '<i>Al</i>', 'tracking_number' => 'T"1', 'tracking_url' => 'javascript:alert(1)',
            'items' => [['quantity' => 2, 'title' => '<script>']],
        ]);

        $this->assertStringNotContainsString('<script>', $mail['html']);
        $this->assertStringNotContainsString('<i>', $mail['html']);
        $this->assertStringNotContainsString('javascript:', $mail['html'] . $mail['text']);
        $this->assertStringContainsString('2 x <script>', $mail['text']);
        $this->assertStringContainsString('T&quot;1', $mail['html']);
    }
}
