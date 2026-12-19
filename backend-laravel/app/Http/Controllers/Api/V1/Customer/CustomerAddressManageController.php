<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Requests\CustomerAddressRequest;
use App\Http\Resources\Customer\CustomerAddressResource;
use App\Interfaces\AddressManageInterface;
use App\Models\CustomerAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CustomerAddressManageController extends Controller
{
    public function __construct(protected AddressManageInterface $addressRepo)
    {
    }

    public function addAddress(CustomerAddressRequest $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        try {
            $request['customer_id'] = auth('api_customer')->user()->id;
            $result = $this->addressRepo->setAddress($request->all());

            if ($result !== true) {
                return response()->json([
                    'status' => false,
                    'status_code' => 500,
                    'message' => $result,
                ], 500);
            }

            return response()->json([
                'status' => true,
                'status_code' => 201,
                'message' => __('messages.save_success', ['name' => 'Address']),
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateAddress(CustomerAddressRequest $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }

        try {
            $customerId = (int) auth('api_customer')->id();
            $owned = CustomerAddress::where('id', (int) $request->id)
                ->where('customer_id', $customerId)
                ->exists();
            if (! $owned) {
                return response()->json([
                    'status' => false,
                    'status_code' => 404,
                    'message' => __('messages.data_not_found'),
                ], 404);
            }

            $result = $this->addressRepo->updateAddress((int) $request->id, $request->all());

            if ($result !== true) {
                return response()->json([
                    'status' => false,
                    'status_code' => 404,
                    'message' => $result,
                ], 404);
            }

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.update_success', ['name' => 'Address']),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function listAddresses(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $id = $request->input('id');
        $type = $request->input('type');
        $status = $request->input('status');
        $addresses = $this->addressRepo->getAddress($id, $type, $status);

        return CustomerAddressResource::collection($addresses);
    }

    public function getAddressById(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        try {
            $address = $this->addressRepo->getAddressById((int) $request->id);
            if (! $address instanceof CustomerAddress) {
                return response()->json([
                    'status' => false,
                    'status_code' => 404,
                    'message' => __('messages.data_not_found'),
                ], 404);
            }

            return response()->json(new CustomerAddressResource($address));
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function defaultAddress(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $validatedData = Validator::make($request->all(), [
            'id' => 'required|integer',
            'is_default' => 'required|boolean',
        ]);
        if ($validatedData->fails()) {
            return response()->json([
                'errors' => $validatedData->errors(),
            ], 422);
        }
        try {
            $customerId = (int) auth('api_customer')->id();
            $address = CustomerAddress::where('id', (int) $request->id)
                ->where('customer_id', $customerId)
                ->first();

            if (! $address) {
                return response()->json([
                    'status' => false,
                    'status_code' => 404,
                    'message' => __('messages.data_not_found'),
                ], 404);
            }

            $payload = $request->all();
            $payload['customer_id'] = $customerId;
            $this->addressRepo->handleDefaultAddress($payload);

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.update_success', ['name' => 'Address']),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteAddress(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        try {
            $address = CustomerAddress::where('id', (int) $request->id)
                ->where('customer_id', (int) auth('api_customer')->id())
                ->first();

            if (! $address) {
                return response()->json([
                    'status' => false,
                    'message' => __('messages.data_not_found'),
                ], 404);
            }

            $address->delete();

            return response()->json([
                'message' => __('messages.delete_success', ['name' => 'Address']),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
