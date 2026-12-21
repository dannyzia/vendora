@php
$mcShipment = \Ashikul\MultiCourier\Models\Shipment::where('order_id',$order->getKey())->latest()->first();
$mcFraud = \Ashikul\MultiCourier\Models\FraudCheck::where('order_id',$order->getKey())->latest()->first();
$mcPhone = optional($order->shippingAddress)->phone ?: optional($order->user)->phone;
$mcPathao = (bool) setting('multi_courier_pathao_enabled', false);
$mcSteadfast = (bool) setting('multi_courier_steadfast_enabled', false);
$mcFraudEnabled = (bool) setting('multi_courier_fraud_enabled', false);
@endphp
<div class="card mt-3" id="multi-courier-card">
<div class="card-header"><h4 class="card-title">Multi Courier BD</h4></div>
<div class="card-body">
@if($mcFraudEnabled)
    <h5>BD Courier Fraud Check</h5>
    @if($mcFraud)
        <div class="alert alert-{{ $mcFraud->risk==='high'?'danger':($mcFraud->risk==='medium'?'warning':'success') }}">
            <div><strong>Total:</strong> {{ $mcFraud->total }} &nbsp; <strong>Success:</strong> {{ $mcFraud->success }} &nbsp; <strong>Cancel:</strong> {{ $mcFraud->cancel }}</div>
            <div><strong>Success rate:</strong> {{ $mcFraud->success_rate }}% &nbsp; <strong>Risk:</strong> {{ ucfirst($mcFraud->risk) }}</div>
        </div>
    @else
        <p class="text-secondary">এই order-এর fraud check এখনো করা হয়নি।</p>
    @endif
    <button type="button" class="btn btn-warning mc-fraud mb-3">{{ $mcFraud ? 'Recheck Fraud' : 'Check Fraud' }}</button>
@endif
<hr>
<h5>Send to Courier</h5>
@if($mcShipment)
<p><strong>{{ ucfirst($mcShipment->courier) }}</strong><br>Consignment: {{ $mcShipment->consignment_id ?: '—' }}<br>Status: <span class="badge bg-info">{{ $mcShipment->status }}</span></p>
@endif
<div class="d-flex gap-2 flex-wrap">
@if($mcPathao)<button type="button" class="btn btn-primary mc-send" data-courier="pathao">Send to Pathao</button>@endif
@if($mcSteadfast)<button type="button" class="btn btn-success mc-send" data-courier="steadfast">Send to Steadfast</button>@endif
@if(!$mcPathao && !$mcSteadfast)<span class="text-secondary">Settings থেকে অন্তত একটি courier enable করুন।</span>@endif
@if($mcShipment)<button type="button" class="btn btn-outline-info mc-sync" data-id="{{ $mcShipment->id }}">Recheck Status</button>@endif
</div>
</div></div>
<script>
document.addEventListener('DOMContentLoaded',()=>{const csrf=document.querySelector('meta[name="csrf-token"]')?.content;const post=async(url,data)=>{const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'Accept':'application/json'},body:JSON.stringify(data)});const j=await r.json();if(!r.ok||j.error)throw new Error(j.message||'Request failed');return j};document.querySelectorAll('.mc-send').forEach(b=>b.onclick=async()=>{b.disabled=true;try{await post('{{ route('multi-courier.send') }}',{order_id:{{ $order->getKey() }},courier:b.dataset.courier});Botble.showSuccess('Order sent successfully');location.reload()}catch(e){Botble.showError(e.message)}finally{b.disabled=false}});document.querySelector('.mc-fraud')?.addEventListener('click',async e=>{e.target.disabled=true;try{await post('{{ route('multi-courier.fraud') }}',{order_id:{{ $order->getKey() }},phone:@json($mcPhone)});Botble.showSuccess('Fraud check completed');location.reload()}catch(x){Botble.showError(x.message)}finally{e.target.disabled=false}});document.querySelector('.mc-sync')?.addEventListener('click',async e=>{e.target.disabled=true;try{await post('{{ route('multi-courier.sync', ['shipment' => '__SHIPMENT__']) }}'.replace('__SHIPMENT__', e.target.dataset.id),{});Botble.showSuccess('Status updated');location.reload()}catch(x){Botble.showError(x.message)}finally{e.target.disabled=false}})});
</script>
