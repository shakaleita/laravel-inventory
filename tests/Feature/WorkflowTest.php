<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Product;
class InventoryWorkflowTest extends TestCase {
 use RefreshDatabase;
 public function test_products_and_inventory_adjustment(): void {
  $this->post('/products', ['sku'=>'INV-100','name'=>'Monitor','quantity'=>8,'reorder_level'=>3,'unit_cost_cents'=>10000])->assertRedirect();
  $item=Product::where('sku','INV-100')->firstOrFail();
  $this->assertSame(8,(int)$item->quantity);
  $this->post('/products/'.$item->id.'/adjust',['change'=>-3,'reason'=>'Dispatch'])->assertRedirect();
  $this->assertSame(5,(int)$item->fresh()->quantity);
  $this->post('/products/'.$item->id.'/adjust',['change'=>-99,'reason'=>'Invalid'])->assertSessionHasErrors('change');
  $this->assertSame(5,(int)$item->fresh()->quantity);
 }
 public function test_batch_adjustment_rollback(): void {
  foreach(['A','B'] as $sku)$this->post('/products',['sku'=>'BATCH-'.$sku,'name'=>$sku,'quantity'=>5,'reorder_level'=>1,'unit_cost_cents'=>100])->assertRedirect();
  $a=Product::where('sku','BATCH-A')->firstOrFail();$b=Product::where('sku','BATCH-B')->firstOrFail();
  $changes=[['id'=>$a->id,'expected_quantity'=>5,'change'=>-2,'reason'=>'QA'],['id'=>$b->id,'expected_quantity'=>5,'change'=>-6,'reason'=>'QA']];
  $this->postJson('/api/products/batch-adjust',['changes'=>$changes])->assertStatus(422);
  $this->assertSame(5,(int)$a->fresh()->quantity);
  $this->assertSame(1,$a->movements()->count());
  $changes[1]['change']=-1;
  $this->postJson('/api/products/batch-adjust',['changes'=>$changes])->assertOk()->assertJson(['processed'=>2]);
  $this->assertSame(3,(int)$a->fresh()->quantity);
  $this->assertSame(4,(int)$b->fresh()->quantity);
  $this->postJson('/api/products/batch-adjust',['changes'=>$changes])->assertStatus(422);
 }
}
