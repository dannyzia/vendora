<div class="form-group mb-3">
    <label class="text-title-field">
        <input type="checkbox" name="enable_auction" value="1" 
               {{ old('enable_auction', $product->getMetaData('enable_auction', true) ? 1 : 0) ? 'checked' : '' }}
               id="enable_auction">
        {{ __('Enable Auction for this product') }}
    </label>
    <span class="help-block">{{ __('When enabled, this product will be sold via auction instead of regular purchase') }}</span>
</div>

<div id="auction-settings" style="display: none;">
    <div class="row">
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field required">{{ __('Starting Price') }}</label>
                <input type="number" step="0.01" name="auction_starting_price" 
                       class="form-control" 
                       value="{{ old('auction_starting_price', $product->getMetaData('auction_starting_price', true) ?: '') }}"
                       placeholder="{{ __('Starting bid price') }}">
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field">{{ __('Reserve Price') }}</label>
                <input type="number" step="0.01" name="auction_reserve_price" 
                       class="form-control" 
                       value="{{ old('auction_reserve_price', $product->getMetaData('auction_reserve_price', true) ?: '') }}"
                       placeholder="{{ __('Minimum price to sell (hidden from buyers)') }}">
                <span class="help-block">{{ __('Optional: Auction must reach this price to sell') }}</span>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field">{{ __('Buy Now Price') }}</label>
                <input type="number" step="0.01" name="auction_buy_now_price" 
                       class="form-control" 
                       value="{{ old('auction_buy_now_price', $product->getMetaData('auction_buy_now_price', true) ?: '') }}"
                       placeholder="{{ __('Instant purchase price') }}">
                <span class="help-block">{{ __('Optional: Allow instant purchase at this price') }}</span>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field required">{{ __('Auction Duration (Days)') }}</label>
                <input type="number" name="auction_duration" 
                       class="form-control" 
                       min="1" max="30"
                       value="{{ old('auction_duration', $product->getMetaData('auction_duration', true) ?: '7') }}"
                       placeholder="7">
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field required">{{ __('Condition') }}</label>
                <select name="auction_condition" class="form-control">
                    <option value="new" {{ old('auction_condition', $product->getMetaData('auction_condition', true) ?: 'new') == 'new' ? 'selected' : '' }}>
                        {{ __('New') }}
                    </option>
                    <option value="used" {{ old('auction_condition', $product->getMetaData('auction_condition', true) ?: 'new') == 'used' ? 'selected' : '' }}>
                        {{ __('Used') }}
                    </option>
                    <option value="refurbished" {{ old('auction_condition', $product->getMetaData('auction_condition', true) ?: 'new') == 'refurbished' ? 'selected' : '' }}>
                        {{ __('Refurbished') }}
                    </option>
                </select>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field">
                    <input type="checkbox" name="auction_auto_extend" value="1"
                           {{ old('auction_auto_extend', $product->getMetaData('auction_auto_extend', true) ? 1 : 0) ? 'checked' : '' }}>
                    {{ __('Auto-extend auction') }}
                </label>
                <span class="help-block">{{ __('Extends auction by 10 minutes if bid placed near end') }}</span>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field">{{ __('Shipping Cost') }}</label>
                <input type="number" step="0.01" name="auction_shipping_cost" 
                       class="form-control" 
                       value="{{ old('auction_shipping_cost', $product->getMetaData('auction_shipping_cost', true) ?: '') }}"
                       placeholder="{{ __('Shipping cost') }}">
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="form-group mb-3">
                <label class="text-title-field">{{ __('Location') }}</label>
                <input type="text" name="auction_location" 
                       class="form-control" 
                       value="{{ old('auction_location', $product->getMetaData('auction_location', true) ?: '') }}"
                       placeholder="{{ __('Item location') }}">
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        function toggleAuctionSettings() {
            if ($('#enable_auction').is(':checked')) {
                $('#auction-settings').slideDown();
            } else {
                $('#auction-settings').slideUp();
            }
        }
        
        toggleAuctionSettings();
        $('#enable_auction').on('change', toggleAuctionSettings);
    });
</script>
