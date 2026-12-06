<?php

namespace App\Http\Requests\Api\V1\Order;

use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', 'string', 'in:CART,BUY_NOW,AUCTION,cart,buy_now,auction'],
            'shipping_method' => ['nullable', 'string', 'in:FAST,EXPRESS,fast,express'],
            'payment_method' => ['nullable', 'string', 'in:COD,VIETQR,BANK_TRANSFER,VNPAY,cod,vietqr,bank_transfer,vnpay'],
            'voucher_code' => ['nullable', 'string', 'max:50'],
            'product_id' => ['required_if:source,BUY_NOW,buy_now', 'nullable', 'integer', 'exists:products,id'],
            'auction_id' => ['required_if:source,AUCTION,auction', 'nullable', 'integer', 'exists:auctions,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'cart_item_ids' => ['nullable', 'array'],
            'cart_item_ids.*' => ['integer'],
            'address_id' => ['nullable', 'integer', 'exists:user_addresses,id'],
            'shipping_address_id' => ['nullable', 'integer', 'exists:user_addresses,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'source.required' => 'Vui lòng xác định nguồn mua hàng (CART, BUY_NOW hoặc AUCTION).',
            'source.in' => 'Nguồn mua hàng không hợp lệ (chỉ chấp nhận CART, BUY_NOW hoặc AUCTION).',
            'shipping_method.in' => 'Phương thức vận chuyển không hợp lệ (chỉ chấp nhận FAST hoặc EXPRESS).',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ (chỉ chấp nhận VNPAY, BANK_TRANSFER, VIETQR hoặc COD).',
            'product_id.required_if' => 'Vui lòng chọn sản phẩm khi mua ngay.',
            'product_id.exists' => 'Sản phẩm đã chọn không tồn tại.',
            'auction_id.required_if' => 'Vui lòng chọn phiên đấu giá để tạo đơn hàng.',
            'auction_id.exists' => 'Phiên đấu giá đã chọn không tồn tại.',
            'quantity.min' => 'Số lượng sản phẩm phải từ 1 trở lên.',
            'address_id.exists' => 'Địa chỉ nhận hàng đã chọn không tồn tại.',
            'shipping_address_id.exists' => 'Địa chỉ nhận hàng đã chọn không tồn tại.',
        ];
    }
}
