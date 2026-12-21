<?php
namespace Ashikul\MultiCourier\Models;
use Botble\Base\Models\BaseModel;
class Shipment extends BaseModel {
    protected $table = 'multi_courier_shipments';
    protected $fillable = ['order_id','courier','merchant_order_id','consignment_id','tracking_code','tracking_url','status','cod_amount','request_payload','response_payload','last_error','sent_at','last_synced_at'];
    protected $casts = ['request_payload'=>'array','response_payload'=>'array','sent_at'=>'datetime','last_synced_at'=>'datetime','cod_amount'=>'float'];
}
