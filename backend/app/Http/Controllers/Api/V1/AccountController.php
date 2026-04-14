<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\UserResource;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    // -------------------------------------------------------------------------
    // Profile endpoints
    // -------------------------------------------------------------------------

    /**
     * GET /api/v1/account/profile
     */
    public function profile(): JsonResponse
    {
        $user = auth('api')->user()->load('roles', 'permissions');

        return (new UserResource($user))->response();
    }

    /**
     * PATCH /api/v1/account/profile
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = auth('api')->user();
        $user->update($request->validated());

        return (new UserResource($user->load('roles', 'permissions')))->response();
    }

    /**
     * POST /api/v1/account/change-password
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        auth('api')->user()->update(['password' => $request->password]);

        return response()->json(['data' => ['message' => 'Password changed successfully.']]);
    }

    // -------------------------------------------------------------------------
    // Account / transaction data endpoints
    // -------------------------------------------------------------------------

    /**
     * GET /api/v1/account
     *
     * Returns the authenticated client's own account summary.
     * Managers and admins may query any user's account via ?user_id={id}.
     */
    public function summary(Request $request): JsonResponse
    {
        $account = $this->resolveAccount($request);

        if (! $account) {
            return response()->json(['message' => 'Account not found.'], 404);
        }

        $this->authorize('view', $account);

        return (new AccountResource($account))->response();
    }

    /**
     * GET /api/v1/account/transactions
     *
     * Paginated transaction list (20/page, newest first).
     * Supports ?user_id= for managers/admins.
     */
    public function transactions(Request $request): JsonResponse
    {
        $account = $this->resolveAccount($request);

        if (! $account) {
            return response()->json(['message' => 'Account not found.'], 404);
        }

        $this->authorize('view', $account);

        $transactions = $account->transactions()
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return TransactionResource::collection($transactions)->response();
    }

    /**
     * GET /api/v1/account/transactions/{transaction}
     *
     * Single transaction detail. Policy ensures the requester owns the
     * parent account (or is a manager/admin).
     */
    public function transaction(Transaction $transaction): JsonResponse
    {
        $this->authorize('view', $transaction->account);

        return (new TransactionResource($transaction))->response();
    }

    // -------------------------------------------------------------------------
    // Admin-only
    // -------------------------------------------------------------------------

    /**
     * GET /api/v1/account/admin-summary
     * Requires: jwt.auth + role:admin
     */
    public function adminSummary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'message' => 'Admin-only summary data.',
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Resolve which account to operate on.
     * - Clients always get their own account (user_id param is ignored).
     * - Managers/admins may specify ?user_id= to target any user.
     */
    private function resolveAccount(Request $request): ?\App\Models\Account
    {
        $user = auth('api')->user();

        if ($request->filled('user_id') && $user->hasAnyRole(['manager', 'admin'])) {
            $target = User::findOrFail($request->integer('user_id'));
            return $target->account;
        }

        return $user->account;
    }
}
