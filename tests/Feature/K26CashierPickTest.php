<?php

namespace Tests\Feature;

use App\Models\Sale;

class K26CashierPickTest extends K26SellFromLocationTest
{
    protected function sellAs($actor, $p, array $extra)
    {
        return $this->actingAs($actor)->postJson('/api/sales', $extra + [
            'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $p->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash', 'cash_received' => 1000000, 'bon_status' => 'lunas',
        ]);
    }

    public function test_same_location_kasir_accepted_and_label_saved(): void
    {
        $p = $this->product([$this->w1->id => 5]);
        $me = $this->user('kasir', $this->w1->id);
        $other = $this->user('kasir', $this->w1->id);
        $this->sellAs($me, $p, ['cashier_id' => $other->id, 'order_label' => 'B 1234 XY'])->assertCreated();
        $s = Sale::first();
        $this->assertSame($other->id, $s->cashier_id);
        $this->assertSame($me->id, $s->created_by);
        $this->assertSame('B 1234 XY', $s->order_label);
    }

    public function test_kasir_of_other_location_or_non_kasir_rejected(): void
    {
        $p = $this->product([$this->w1->id => 5]);
        $me = $this->user('kasir', $this->w1->id);
        $this->sellAs($me, $p, ['cashier_id' => $this->user('kasir', $this->w2->id)->id])->assertStatus(422);
        $this->sellAs($me, $p, ['cashier_id' => $this->user('gudang', $this->w1->id)->id])->assertStatus(422);
        $this->assertSame(0, Sale::count());
    }

    public function test_default_cashier_is_logged_in_user(): void
    {
        $p = $this->product([$this->w1->id => 5]);
        $me = $this->user('kasir', $this->w1->id);
        $this->sellAs($me, $p, [])->assertCreated();
        $this->assertSame($me->id, Sale::first()->cashier_id);
    }
}
