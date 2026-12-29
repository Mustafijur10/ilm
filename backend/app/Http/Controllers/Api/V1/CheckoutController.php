<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payments\Checkout;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Payments\Refunds;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Integrations\Payments\GatewayError;
use App\Integrations\Payments\Gateways;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Everything a payer does. People see only their own orders. */
class CheckoutController extends Controller
{
    private const array RELATIONS = ['user', 'coupon', 'payments', 'refunds'];

    public function __construct(private readonly Checkout $checkout, private readonly Orders $orders) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection(
            Order::where('user_id', $request->user()->id)->whereNot('status', 'expired')
                ->with(self::RELATIONS)->latest('id')->paginate(20),
        );
    }

    public function show(Request $request, Order $order): OrderResource
    {
        return new OrderResource($this->mine($request, $order)->load(self::RELATIONS));
    }

    public function applyCoupon(Request $request, Order $order): Response
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:30']])['code'];
        $this->orders->applyCoupon($this->mine($request, $order), $code);

        return response()->noContent();
    }

    public function removeCoupon(Request $request, Order $order): Response
    {
        $this->orders->removeCoupon($this->mine($request, $order));

        return response()->noContent();
    }

    public function pay(Request $request, Order $order, Gateways $gateways): JsonResponse
    {
        $this->mine($request, $order);
        $allowed = array_filter(PaymentMethod::for($order->currency), $gateways->isReady(...));
        $bank = Rule::requiredIf($request->input('method') === PaymentMethod::Bank->value);
        $data = $request->validate([
            'method' => ['required', Rule::in(array_column($allowed, 'value'))],
            'agree' => ['accepted'],
            'bank_reference' => [$bank, 'nullable', 'string', 'max:60'],
            'slip' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('ilm.documents.image_kb')],
        ]);
        $method = PaymentMethod::from($data['method']);

        if ($method === PaymentMethod::Bank) {
            $this->checkout->payByBank($order, $data['bank_reference'], $request->file('slip'));
            $url = "/checkout/{$order->reference}/result";
        } else {
            $url = $this->checkout->payOnline($order, $method);
        }

        return response()->json(['data' => ['url' => $url]]);
    }

    public function requestRefund(Request $request, Order $order, Refunds $refunds): Response
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['by_mistake', 'not_delivered', 'not_happy', 'other'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $refunds->request($this->mine($request, $order), $data['reason'], $data['note'] ?? null);

        return response()->noContent();
    }

    /** The gateway sends the payer back here. What it says is only a hint: we ask the gateway itself. */
    public function comeBack(Request $request, Payment $payment): RedirectResponse
    {
        try {
            $this->checkout->check($payment, $request->only(['status', 'result', 'val_id']));
        } catch (GatewayError $error) {
            // The result page says "being checked", and the scheduler asks again.
            report($error);
        }

        return redirect()->away(config('ilm.site_url')."/checkout/{$payment->order->reference}/result", 303);
    }

    /** SSLCommerz tells us directly, also when the payer closed the browser. */
    public function sslCommerz(Request $request): Response
    {
        $key = $request->validate(['tran_id' => ['required', 'uuid']])['tran_id'];
        $this->checkout->check(Payment::where('method', PaymentMethod::Card)->where('key', $key)->firstOrFail());

        return response()->noContent();
    }

    private function mine(Request $request, Order $order): Order
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return $order;
    }
}
