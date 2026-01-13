<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\CaisseEntree;
use App\Models\CaisseSortie;
use App\Models\CaisseDepense;
use App\Models\CaisseBudget;
use App\Models\CaisseCloture;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CaisseController extends Controller
{
    /**
     * Afficher la page de gestion de caisse
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        // Vérifier si l'utilisateur connecté a accès à la caisse
        $currentUser = Auth::user();

        if (!$currentUser) {
            return redirect('/login')->with('error', 'Vous devez être connecté pour accéder à la caisse');
        }

        // Vérifier si l'utilisateur est bloqué
        if ($currentUser->caisse_blocked) {
            Log::warning('Tentative d\'accès à la caisse par un utilisateur bloqué', [
                'user_id' => $currentUser->id,
                'user_name' => $currentUser->name,
                'ip' => request()->ip()
            ]);

            return redirect('/home')->with('error', 'Votre accès à la caisse a été bloqué. Contactez l\'administrateur.');
        }

        // Vérifier si l'utilisateur a le droit d'accéder à la caisse (agents internes)
        if (!in_array($currentUser->type_user, ['admin', 'commercial', 'agent_comptoir'])) {
            Log::warning('Tentative d\'accès à la caisse par un utilisateur non autorisé', [
                'user_id' => $currentUser->id,
                'user_name' => $currentUser->name,
                'type_user' => $currentUser->type_user
            ]);

            return redirect('/home')->with('error', 'Vous n\'avez pas accès à la caisse.');
        }

        try {
            // Récupérer tous les agents internes (admin, agent_comptoir, commercial)
            // qui ont accès au CRM
            $users = User::agentsInternes()
                ->actifs()
                ->with(['roles', 'permissions'])
                ->select('id', 'name', 'email', 'matricule', 'type_user', 'etat', 'photo_user', 'crm_permissions', 'caisse_blocked')
                ->get()
                ->map(function($user) {
                    return [
                        'id' => $user->id,
                        'username' => $user->matricule ?? $user->email,
                        'name' => $user->name,
                        'email' => $user->email,
                        'matricule' => $user->matricule,
                        'role' => $user->type_user === 'admin' ? 'admin' : 'agent',
                        'type_user' => $user->type_user,
                        'permissions' => $this->getUserPermissions($user),
                        'active' => $user->etat == 1 && !$user->caisse_blocked,
                        'caisse_blocked' => $user->caisse_blocked,
                        'photo' => $user->full_photo_url,
                        'crm_permissions' => $user->getCrmPermissions()
                    ];
                });

            return view('caisse.caisse', compact('users'));

        } catch (\Exception $e) {
            Log::error('Erreur lors du chargement de la caisse:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // En cas d'erreur, retourner la vue avec un tableau vide
            $users = collect([]);
            return view('caisse.caisse', compact('users'));
        }
    }

    /**
     * Obtenir les permissions d'un utilisateur pour la caisse
     *
     * @param User $user
     * @return array
     */
    private function getUserPermissions($user)
    {
        $permissions = [];

        // Permissions de base pour tous
        $permissions[] = 'dashboard';

        // Permissions selon le type d'utilisateur
        if ($user->type_user === 'admin' || $user->hasRole('Super Admin') || $user->hasRole('Admin')) {
            $permissions = ['dashboard', 'entries', 'exits', 'settings', 'depenses', 'reports'];
        } elseif ($user->type_user === 'commercial') {
            $permissions = ['dashboard', 'entries', 'exits', 'reports'];
        } elseif ($user->type_user === 'agent_comptoir') {
            $permissions = ['dashboard', 'entries', 'exits'];
        }

        // Ajouter les permissions CRM si l'utilisateur en a
        $crmPermissions = $user->getCrmPermissions();
        if (!empty($crmPermissions)) {
            if (in_array('dashboard', $crmPermissions)) {
                $permissions[] = 'crm_dashboard';
            }
            if (in_array('clients', $crmPermissions)) {
                $permissions[] = 'crm_clients';
            }
            if (in_array('invoicing', $crmPermissions)) {
                $permissions[] = 'crm_invoicing';
            }
        }

        return array_unique($permissions);
    }

    /**
     * API pour récupérer les utilisateurs (pour AJAX)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUsers()
    {
        try {
            $users = User::agentsInternes()
                ->actifs()
                ->select('id', 'name', 'email', 'matricule', 'type_user', 'etat', 'photo_user', 'crm_permissions', 'caisse_blocked')
                ->get()
                ->map(function($user) {
                    return [
                        'id' => $user->id,
                        'username' => $user->matricule ?? $user->email,
                        'name' => $user->name,
                        'email' => $user->email,
                        'matricule' => $user->matricule,
                        'role' => $user->type_user === 'admin' ? 'admin' : 'agent',
                        'type_user' => $user->type_user,
                        'permissions' => $this->getUserPermissions($user),
                        'active' => $user->etat == 1 && !$user->caisse_blocked,
                        'caisse_blocked' => $user->caisse_blocked,
                        'photo' => $user->full_photo_url,
                        'crm_permissions' => $user->getCrmPermissions()
                    ];
                });

            return response()->json([
                'success' => true,
                'users' => $users
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des utilisateurs:', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des utilisateurs',
                'users' => []
            ], 500);
        }
    }

    // ==================== ENTRÉES ====================

    public function getEntrees()
    {
        try {
            $entrees = CaisseEntree::with('creator:id,name,matricule')
                ->orderBy('date', 'desc')
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $entrees
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur récupération entrées:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    public function storeEntree(Request $request)
    {
        try {
            $validated = $request->validate([
                'uuid' => 'required|string|unique:caisse_entrees,uuid',
                'date' => 'required|date',
                'ref' => 'required|string|unique:caisse_entrees,ref',
                'nom' => 'required|string',
                'prenoms' => 'required|string',
                'categorie' => 'required|string',
                'nature' => 'required|string',
                'montant' => 'required|numeric|min:0',
                'mode_paiement' => 'required|string',
                'detail_prestations' => 'nullable|array',
                'tiers_nom' => 'nullable|string',
                'montant_verse_tiers' => 'nullable|numeric|min:0',
                'created_by_username' => 'required|string'
            ]);

            $validated['created_by_user_id'] = Auth::id();

            $entree = CaisseEntree::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Entrée enregistrée avec succès',
                'data' => $entree
            ], 201);
        } catch (\Exception $e) {
            Log::error('Erreur création entrée:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    public function updateEntree(Request $request, $uuid)
    {
        try {
            $entree = CaisseEntree::where('uuid', $uuid)->firstOrFail();

            $validated = $request->validate([
                'date' => 'required|date',
                'nom' => 'required|string',
                'prenoms' => 'required|string',
                'categorie' => 'required|string',
                'nature' => 'required|string',
                'montant' => 'required|numeric|min:0',
                'mode_paiement' => 'required|string',
                'detail_prestations' => 'nullable|array',
                'tiers_nom' => 'nullable|string',
                'montant_verse_tiers' => 'nullable|numeric|min:0',
            ]);

            $entree->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Entrée modifiée avec succès',
                'data' => $entree
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur modification entrée:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    public function deleteEntree($uuid)
    {
        try {
            $entree = CaisseEntree::where('uuid', $uuid)->firstOrFail();
            $entree->delete();

            return response()->json([
                'success' => true,
                'message' => 'Entrée supprimée avec succès'
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur suppression entrée:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    // ==================== SORTIES ====================

    public function getSorties()
    {
        try {
            $sorties = CaisseSortie::with('creator:id,name,matricule')
                ->orderBy('date', 'desc')
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json(['success' => true, 'data' => $sorties]);
        } catch (\Exception $e) {
            Log::error('Erreur récupération sorties:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    public function storeSortie(Request $request)
    {
        try {
            $validated = $request->validate([
                'uuid' => 'required|string|unique:caisse_sorties,uuid',
                'date' => 'required|date',
                'ref' => 'required|string|unique:caisse_sorties,ref',
                'beneficiaire' => 'required|string',
                'motif' => 'required|string',
                'montant' => 'required|numeric|min:0',
                'mode_paiement' => 'required|string',
                'remarques' => 'nullable|string',
                'created_by_username' => 'required|string'
            ]);

            $validated['created_by_user_id'] = Auth::id();
            $sortie = CaisseSortie::create($validated);

            return response()->json(['success' => true, 'message' => 'Sortie enregistrée', 'data' => $sortie], 201);
        } catch (\Exception $e) {
            Log::error('Erreur création sortie:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    public function updateSortie(Request $request, $uuid)
    {
        try {
            $sortie = CaisseSortie::where('uuid', $uuid)->firstOrFail();
            $validated = $request->validate([
                'date' => 'required|date',
                'beneficiaire' => 'required|string',
                'motif' => 'required|string',
                'montant' => 'required|numeric|min:0',
                'mode_paiement' => 'required|string',
                'remarques' => 'nullable|string',
            ]);

            $sortie->update($validated);
            return response()->json(['success' => true, 'message' => 'Sortie modifiée', 'data' => $sortie]);
        } catch (\Exception $e) {
            Log::error('Erreur modification sortie:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    public function deleteSortie($uuid)
    {
        try {
            $sortie = CaisseSortie::where('uuid', $uuid)->firstOrFail();
            $sortie->delete();
            return response()->json(['success' => true, 'message' => 'Sortie supprimée']);
        } catch (\Exception $e) {
            Log::error('Erreur suppression sortie:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    // ==================== STATISTIQUES ====================

    public function getStats(Request $request)
    {
        try {
            $dateDebut = $request->get('date_debut');
            $dateFin = $request->get('date_fin');

            $stats = [
                'total_entrees' => CaisseEntree::whereBetween('date', [$dateDebut, $dateFin])->sum('montant'),
                'total_sorties' => CaisseSortie::whereBetween('date', [$dateDebut, $dateFin])->sum('montant'),
                'nb_entrees' => CaisseEntree::whereBetween('date', [$dateDebut, $dateFin])->count(),
                'nb_sorties' => CaisseSortie::whereBetween('date', [$dateDebut, $dateFin])->count(),
            ];

            $stats['solde'] = $stats['total_entrees'] - $stats['total_sorties'];

            return response()->json(['success' => true, 'data' => $stats]);
        } catch (\Exception $e) {
            Log::error('Erreur stats:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    // ==================== PERMISSIONS ====================

    /**
     * Récupérer les permissions caisse de l'utilisateur connecté
     */
    public function getMyPermissions()
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Non authentifié'], 401);
            }

            $permissions = $user->caisse_permissions ?? $this->getUserPermissions($user);

            return response()->json([
                'success' => true,
                'permissions' => $permissions,
                'user_id' => $user->id,
                'timestamp' => time()
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur récupération permissions:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    /**
     * Sauvegarder les permissions caisse d'un utilisateur
     */
    public function updateUserPermissions(Request $request, $userId)
    {
        try {
            $validated = $request->validate([
                'permissions' => 'required|array',
                'permissions.*' => 'required|string'
            ]);

            $user = User::findOrFail($userId);
            $user->caisse_permissions = $validated['permissions'];
            $user->save();

            Log::info('Permissions caisse mises à jour', [
                'user_id' => $userId,
                'permissions' => $validated['permissions'],
                'updated_by' => Auth::id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Permissions mises à jour',
                'permissions' => $validated['permissions']
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur mise à jour permissions:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Erreur serveur'], 500);
        }
    }

    /**
     * Bloquer/Débloquer un utilisateur de la caisse
     */
    public function toggleUserBlock($userId)
    {
        try {
            $user = User::findOrFail($userId);

            // Vérifier que ce n'est pas l'utilisateur connecté lui-même
            if ($user->id === Auth::id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous ne pouvez pas modifier votre propre statut'
                ], 403);
            }

            // Inverser le statut de blocage
            $user->caisse_blocked = !$user->caisse_blocked;
            $user->save();

            $action = $user->caisse_blocked ? 'bloqué' : 'débloqué';

            Log::info("Utilisateur {$action} de la caisse", [
                'user_id' => $userId,
                'user_name' => $user->name,
                'caisse_blocked' => $user->caisse_blocked,
                'updated_by' => Auth::id()
            ]);

            return response()->json([
                'success' => true,
                'message' => "Utilisateur {$action} avec succès",
                'caisse_blocked' => $user->caisse_blocked
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur blocage/déblocage utilisateur:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur serveur'
            ], 500);
        }
    }
}
