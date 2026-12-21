<?php
namespace Ashikul\MultiCourier\Models;
use Botble\Base\Models\BaseModel;
class FraudCheck extends BaseModel {
    protected $table = 'multi_courier_fraud_checks';
    protected $fillable = ['order_id','phone','total','success','cancel','success_rate','risk','breakdown','raw_response','last_error'];
    protected $casts = ['breakdown'=>'array','raw_response'=>'array','success_rate'=>'float'];
}
