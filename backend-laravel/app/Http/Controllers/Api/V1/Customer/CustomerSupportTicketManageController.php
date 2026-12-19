<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Requests\SupportTicketRequest;
use App\Http\Resources\Com\Pagination\PaginationResource;
use App\Http\Resources\Com\SupportTicket\SupportTicketDetailsResource;
use App\Http\Resources\Com\SupportTicket\SupportTicketMessageResource;
use App\Http\Resources\Com\SupportTicket\SupportTicketResource;
use App\Interfaces\SupportTicketSystemInterface;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class CustomerSupportTicketManageController extends Controller
{
    public function __construct(protected SupportTicketSystemInterface $ticketRepo)
    {
    }

    public function listSupportTickets(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $filters = $request->only([
            'search',
            'priority',
            'department_id',
            'status',
            'per_page',
        ]);
        $tickets = $this->ticketRepo->getCustomerTickets($filters);

        return response()->json([
            'data' => SupportTicketResource::collection($tickets),
            'meta' => new PaginationResource($tickets),
        ], 200);
    }

    public function getSupportTicketById(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $customer = auth('api_customer')->user();
        $validator = Validator::make(['ticket_id' => $request->ticket_id], [
            'ticket_id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }
        $ticket = Ticket::where('id', (int) $request->ticket_id)
            ->where('customer_id', (int) $customer->id)
            ->first();
        if (! $ticket) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 404);
        }
        $ticketDetails = $this->ticketRepo->getTicketById($ticket->id);
        if ($ticketDetails) {
            return response()->json([
                'data' => new SupportTicketDetailsResource($ticketDetails),
            ], 200);
        }

        return response()->json([
            'message' => __('messages.data_not_found'),
        ], 404);
    }

    public function createSupportTicket(SupportTicketRequest $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $request['customer_id'] = auth('api_customer')->user()->id;
        $success = $this->ticketRepo->createTicket($request->all());
        if ($success) {
            return response()->json([
                'message' => __('messages.save_success', ['name' => 'Support Ticket']),
            ], 200);
        }

        return response()->json([
            'message' => __('messages.save_failed', ['name' => 'Support Ticket']),
        ], 500);
    }

    public function updateSupportTicket(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $customer = auth('api_customer')->user();
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
            'department_id' => 'nullable|exists:departments,id',
            'title' => 'nullable|string|max:255',
            'priority' => 'nullable|in:low,high,medium,urgent',
            'subject' => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 422);
        }
        $ticket = Ticket::where('id', (int) $request->id)
            ->where('customer_id', (int) $customer->id)
            ->first();
        if (! $ticket) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 404);
        }
        if ((int) $ticket->status === 0) {
            return response()->json([
                'message' => __('messages.ticket.closed'),
            ], 422);
        }
        try {
            $this->ticketRepo->updateTicket($request->only([
                'id',
                'department_id',
                'title',
                'priority',
                'subject',
            ]));

            return response()->json([
                'message' => __('messages.update_success', ['name' => 'Support Ticket']),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function resolveSupportTicket(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $customer = auth('api_customer')->user();
        $ticketId = (int) $request->input('ticket_id');
        if ($ticketId <= 0) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }

        $ticket = Ticket::where('id', $ticketId)
            ->where('customer_id', (int) $customer->id)
            ->first();
        if (! $ticket) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 404);
        }

        try {
            $this->ticketRepo->resolveTicket($ticket->id);

            return response()->json([
                'message' => __('messages.ticket.resolved'),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function addTicketMessage(Request $request)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $customer = auth('api_customer')->user();
        $validator = Validator::make($request->all(), [
            'ticket_id' => 'required|integer',
            'message' => 'nullable|string',
            'file' => 'nullable|file|mimes:jpg,png,jpeg,webp,zip,pdf|max:2048',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $ticket = Ticket::where('id', (int) $request->ticket_id)
            ->where('customer_id', (int) $customer->id)
            ->first();
        if (! $ticket) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 404);
        }

        if (! $request->file('file') && (is_null($request->message) || trim((string) $request->message) === '')) {
            return response()->json([
                'status' => false,
                'message' => 'Both file and message cannot be empty',
            ], 422);
        }

        $filename = null;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $timestamp = now()->timestamp;
            $email = str_replace(['@', '.'], '_', (string) $customer->email);
            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) $file->getClientOriginalName());
            $filename = 'uploads/support-ticket/' . $timestamp . '_' . $email . '_' . $safeName;
            Storage::disk('import')->put($filename, file_get_contents($file->getRealPath()));
        }

        $messageDetails = [
            'ticket_id' => $ticket->id,
            'sender_id' => $customer->id,
            'sender_role' => 'customer_level',
            'message' => $request->message,
            'file' => $filename,
        ];
        $message = $this->ticketRepo->addMessage($messageDetails);
        $ticket->touch();

        return response()->json([
            'status' => 'success',
            'message' => __('messages.support_ticket.message.sent'),
            'data' => $message,
        ], 201);
    }

    public function ticketMessages(Request $request, $ticket_id)
    {
        if (! auth('api_customer')->check()) {
            return unauthorized_response();
        }
        $customer = auth('api_customer')->user();
        $ticketId = (int) $ticket_id;

        $ticket = Ticket::where('id', $ticketId)
            ->where('customer_id', (int) $customer->id)
            ->first();
        if (! $ticket) {
            return response()->json([
                'status' => false,
                'message' => __('messages.data_not_found'),
            ], 404);
        }

        $request['ticket_id'] = $ticket->id;
        $ticketMessages = $this->ticketRepo->getTicketMessages($request->all());

        return response()->json([
            'status' => true,
            'status_code' => 200,
            'data' => SupportTicketMessageResource::collection($ticketMessages),
        ]);
    }
}
