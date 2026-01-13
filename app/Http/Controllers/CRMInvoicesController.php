<?php

namespace App\Http\Controllers;

use App\Models\CRMInvoice;
use App\Models\CRMClient;
use App\Models\CRMPayment;
use App\Models\CRMActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CRMInvoicesController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $user = Auth::user();
        
        $query = CRMInvoice::with('client');
        
        if (!$user->hasAnyRole(['Super Admin', 'Admin', 'Agent Comptoir', 'Commercial'])) {
            $query->where('user_id', $user->id);
        }
        
        $invoices = $query->orderBy('created_at', 'desc')->paginate(100);
        
        return response()->json([
            'success' => true,
            'invoices' => $invoices
        ]);
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'client_id' => 'required|exists:crm_clients,id',
                'service' => 'required|string|max:255',
                'amount' => 'required|numeric|min:0',
                'due_date' => 'required|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            $client = CRMClient::findOrFail($request->client_id);

            $invoice = CRMInvoice::create([
                'client_id' => $client->id,
                'client_name' => $client->nom . ' ' . ($client->prenoms ?? ''),
                'service' => $request->service,
                'amount' => $request->amount,
                'due_date' => $request->due_date,
                'agent' => $user->name,
                'notes' => $request->notes,
                'user_id' => $user->id,
            ]);

            CRMActivity::create([
                'action' => 'Nouvelle Facture',
                'details' => "Facture {$invoice->number} créée pour {$client->nom}",
                'user_name' => $user->name,
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Facture créée avec succès',
                'invoice' => $invoice
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function recordPayment(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'amount' => 'required|numeric|min:0',
                'payment_date' => 'nullable|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            $invoice = CRMInvoice::findOrFail($id);

            DB::beginTransaction();

            $payment = CRMPayment::create([
                'invoice_id' => $invoice->id,
                'amount' => $request->amount,
                'payment_date' => $request->payment_date ?? now(),
                'payment_method' => $request->payment_method,
                'notes' => $request->notes,
                'user_id' => $user->id,
            ]);

            $invoice->paid_amount += $request->amount;
            $invoice->save();

            CRMActivity::create([
                'action' => 'Paiement Enregistré',
                'details' => "Paiement de {$request->amount} FCFA pour facture {$invoice->number}",
                'user_name' => $user->name,
                'user_id' => $user->id,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Paiement enregistré avec succès',
                'invoice' => $invoice->fresh(),
                'payment' => $payment
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $user = Auth::user();

            if (!$user->hasAnyRole(['Super Admin', 'Admin'])) {
                return response()->json([
                    'success' => false,
                    'error' => 'Seuls les administrateurs peuvent supprimer des factures'
                ], 403);
            }

            $invoice = CRMInvoice::findOrFail($id);
            $invoiceNumber = $invoice->number;
            
            $invoice->delete();

            CRMActivity::create([
                'action' => 'Suppression Facture',
                'details' => "Facture {$invoiceNumber} supprimée",
                'user_name' => $user->name,
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Facture supprimée avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}