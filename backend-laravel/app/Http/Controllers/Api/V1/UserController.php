<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role as UserRole;
use App\Http\Requests\UserCreateRequest;
use App\Http\Resources\Deliveryman\DeliverymanDetailsResource;
use App\Http\Resources\User\UserDetailsResource;
use App\Http\Resources\UserResource;
use App\Jobs\SendDynamicEmailJob;
use App\Mail\EmailVerificationMail;
use App\Models\Customer;
use App\Models\DeliveryMan;
use App\Models\EmailTemplate;
use App\Models\SellerApplication;
use App\Services\Seller\SellerOnboardingService;
use App\Models\StoreSeller;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\Auth\AdminGoogleAuthService;
use App\Services\MediaService;
use Carbon\Carbon;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Socialite\Facades\Socialite;
use Spatie\Permission\Models\Role;


class UserController extends Controller
{

    public $repository;
    protected $mediaService;
    protected AdminGoogleAuthService $adminGoogleAuth;

    public function __construct(
        UserRepository $repository,
        MediaService $mediaService,
        AdminGoogleAuthService $adminGoogleAuth
    )
    {
        $this->repository = $repository;
        $this->mediaService = $mediaService;
        $this->adminGoogleAuth = $adminGoogleAuth;
    }


    public function redirectToFacebook(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role' => 'required',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors());
        }
        $role = $request->role ?? 'user'; // Default to 'user' if not provided
        return Socialite::driver('facebook')
            ->with([
                'client_id' => com_option_get('com_facebook_app_id'),
                'client_secret' => com_option_get('com_facebook_client_secret'),
                'redirect_uri' => com_option_get('com_facebook_client_callback_url'),
                'state' => $role
            ])
            ->scopes(['email']) // Request the 'email' scope
            ->stateless()
            ->redirect();
    }

    public function handleFacebookCallback(Request $request)
    {
        try {
            $user = Socialite::driver('facebook')
                ->with([
                    'client_id' => com_option_get('com_facebook_app_id'),
                    'client_secret' => com_option_get('com_facebook_client_secret'),
                    'redirect_uri' => com_option_get('com_facebook_client_callback_url'),
                ])
                ->stateless()
                ->user();

            $facebook_id = $user->id;
            $email = $user->email;
            $name = $user->name;

            // Retrieve the role from the OAuth state parameter
            $role = $request->input('state', 'user'); // Default to 'user'
            $frontendUrl = config('app.frontend_url');
            // Find or create a user in the database
            if ($role == 'customer') {
                $existingUser = Customer::where('facebook_id', $facebook_id)
                    ->orWhere('email', $email)->first();
            } elseif ($role == 'seller') {
                $existingUser = User::where('facebook_id', $facebook_id)
                    ->orWhere('email', $email)->first();
            } elseif ($role == 'deliveryman') {
                $existingUser = User::where('facebook_id', $facebook_id)
                    ->orWhere('email', $email)->first();
            } else {
                $existingUser = User::where('facebook_id', $facebook_id)
                    ->orWhere('email', $email)->first();
            }

            if ($existingUser) {
                // Update Facebook ID if missing
                if (!$existingUser->facebook_id) {
                    $existingUser->update(['facebook_id' => $facebook_id]);
                }

                // Generate a Sanctum token for API access
                $token = $existingUser->createToken('social_auth_token');
                $accessToken = $token->accessToken;
                $accessToken->expires_at = Carbon::now()->addMinutes((int)config('sanctum.expiration', 60));
                $accessToken->save();

                return redirect()->away($frontendUrl . '?' . http_build_query([
                        'success' => true,
                        'message' => __('auth.social.login'),
                        "token" => $token->plainTextToken,
                        'expires_at' => $accessToken->expires_at->format('Y-m-d H:i:s'),
                        'email_verified' => (bool)$existingUser->email_verified,
                        'account_status' => $existingUser->deactivated_at ? 'deactivated' : 'active',
                        'marketing_email' => (bool)$existingUser->marketing_email,
                        'activity_notification' => (bool)$existingUser->activity_notification,
                    ]));
            }

            // Create a new user
            if ($role == 'customer') {
                $newUser = Customer::create([
                    'first_name' => $name,
                    'email' => $email,
                    'slug' => username_slug_generator($name),
                    'facebook_id' => $facebook_id,
                    'password' => Hash::make('123456dummy'), // Dummy password
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                ]);
            } elseif ($role == 'seller') {
                $newUser = User::create([
                    'first_name' => $name,
                    'email' => $email,
                    'slug' => username_slug_generator($name),
                    'facebook_id' => $facebook_id,
                    'password' => Hash::make('123456dummy'),
                    'activity_scope' => 'store_level',
                    'store_owner' => 1,
                    'status' => 1,
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                ]);
            } elseif ($role == 'deliveryman') {
                $newUser = User::create([
                    'first_name' => $name,
                    'email' => $email,
                    'slug' => username_slug_generator($name),
                    'facebook_id' => $facebook_id,
                    'password' => Hash::make('123456dummy'),
                    'activity_scope' => 'delivery_level',
                    'store_owner' => 0,
                    'status' => 0,
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                ]);
            } else {
                $newUser = User::create([
                    'first_name' => $name,
                    'email' => $email,
                    'slug' => username_slug_generator($name),
                    'facebook_id' => $facebook_id,
                    'password' => Hash::make('123456dummy'),
                    'activity_scope' => null,
                    'store_owner' => 0,
                    'status' => 1,
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                ]);
            }

            // Generate a Sanctum token for the new user
            $token = $newUser->createToken('social_auth_token');
            $accessToken = $token->accessToken;
            $accessToken->expires_at = Carbon::now()->addMinutes((int)config('sanctum.expiration', 60));
            $accessToken->save();

            return redirect()->away($frontendUrl . '?' . http_build_query([
                    'success' => true,
                    'message' => __('auth.social.login'),
                    "token" => $token->plainTextToken,
                    'expires_at' => $accessToken->expires_at->format('Y-m-d H:i:s'),
                    'email_verified' => $newUser->email_verified,
                    'account_status' => $newUser->deactivated_at ? 'deactivated' : 'active',
                    'marketing_email' => $newUser->marketing_email,
                    'activity_notification' => $newUser->activity_notification,
                ]));

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Facebook authentication failed!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    public function redirectToGoogle(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role' => 'required',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors());
        }
        $role = $request->role ?? 'user'; // Default to 'user' if not provided

        if ($role === 'admin') {
            if (!$this->adminGoogleAuth->enabled()) {
                abort(404);
            }

            $state = $this->adminGoogleAuth->begin((string) $request->query('locale', 'tr'));
            $redirectUri = $this->adminGoogleRedirectUri();
        } else {
            $state = $role;
            $redirectUri = com_option_get('com_google_client_callback_url');
        }

        /** @var \Laravel\Socialite\Two\GoogleProvider */
        return Socialite::driver('google')
            ->scopes(['email', 'profile'])
            ->with([
                'client_id' => com_option_get('com_google_app_id'),
                'redirect_uri' => $redirectUri,
                'prompt' => 'select_account',  // Forces Google to ask for account selection
                'state' => $state
            ])
            ->stateless()
            ->redirect();
    }


    public function handleGoogleCallback(Request $request)
    {
        $state = (string) $request->input('state', '');
        $adminStatePayload = null;

        if ($this->adminGoogleAuth->isAdminState($state)) {
            $adminStatePayload = $this->adminGoogleAuth->consumeState($state);
            $locale = $this->adminGoogleAuth->normalizeLocale(
                (string) ($adminStatePayload['locale'] ?? 'tr')
            );

            if (!$adminStatePayload) {
                return $this->redirectToAdminGoogleCallback($locale, ['error' => 'invalid_state']);
            }
        }

        try {
            $googleUser = Socialite::driver('google')->with([
                'client_id' => com_option_get('com_google_app_id'),
                'client_secret' => com_option_get('com_google_client_secret'),
                'redirect_uri' => $adminStatePayload
                    ? $this->adminGoogleRedirectUri()
                    : com_option_get('com_google_client_callback_url'),
            ])->stateless()->user();
        } catch (\Throwable $exception) {
            if ($adminStatePayload) {
                return $this->redirectToAdminGoogleCallback($locale, ['error' => 'provider_failed']);
            }

            throw $exception;
        }

        if ($adminStatePayload) {
            return $this->handleAdminGoogleCallback($adminStatePayload, $googleUser);
        }

        $google_id = $googleUser->getId();
        $google_email = $googleUser->getEmail();
        $name = $googleUser->getName();
        // Retrieve the role from the OAuth state parameter
        $role = $state ?: 'user'; // Default to 'user'
        if ($role == 'customer') {
            $frontendUrl = config('app.frontend_url');
        } elseif ($role == 'seller') {
            $frontendUrl = config('app.frontend_url') . '/seller/dashboard';
        } else {
            $frontendUrl = config('app.frontend_url');
        }
        // Find or create a user in the database
        if ($role == 'customer') {
            $existingUser = Customer::where('google_id', $google_id)
                ->orWhere('email', $google_email)->first();
        } else {
            $existingUser = User::where('google_id', $google_id)
                ->orWhere('email', $google_email)->first();
        }

        if ($existingUser) {
            // Update the user's Google ID if it's missing
            if (!$existingUser->google_id) {
                $existingUser->update(['google_id' => $google_id]);
            }

            // Generate a Sanctum token for the existing user
            $token = $existingUser->createToken('social_auth_token');
            $accessToken = $token->accessToken;
            $accessToken->expires_at = Carbon::now()->addMinutes((int)config('sanctum.expiration', 60));
            $accessToken->save();
            return redirect()->away($frontendUrl . '?' . http_build_query([
                    'success' => true,
                    'message' => __('auth.social.login'),
                    "token" => $token->plainTextToken,
                    'expires_at' => $accessToken->expires_at->format('Y-m-d H:i:s'),
                    'email_verified' => (bool)$existingUser->email_verified,
                    'account_status' => $existingUser->deactivated_at ? 'deactivated' : 'active',
                    'marketing_email' => (bool)$existingUser->marketing_email,
                    'activity_notification' => (bool)$existingUser->activity_notification,
                ]));
        } else {
            // Create a new user in the database
            if ($role == 'customer') {
                $newUser = Customer::create([
                    'first_name' => $name,
                    'email' => $google_email,
                    'slug' => username_slug_generator($name),
                    'google_id' => $google_id,
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                    'password' => Hash::make('123456dummy'),
                ]);
            } elseif ($role == 'seller') {
                $newUser = User::create([
                    'first_name' => $name,
                    'email' => $google_email,
                    'slug' => username_slug_generator($name),
                    'google_id' => $google_id,
                    'password' => Hash::make('123456dummy'),
                    'activity_scope' => 'store_level',
                    'store_owner' => 1,
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                    'status' => 1,
                ]);
            } elseif ($role == 'deliveryman') {
                $newUser = User::create([
                    'first_name' => $name,
                    'email' => $google_email,
                    'slug' => username_slug_generator($name),
                    'google_id' => $google_id,
                    'password' => Hash::make('123456dummy'),
                    'activity_scope' => 'delivery_level',
                    'store_owner' => 0,
                    'email_verified' => 1,
                    'email_verified_at' => Carbon::now(),
                    'status' => 1,
                ]);
            } else {
                $newUser = User::create([
                    'first_name' => $name,
                    'email' => $google_email,
                    'slug' => username_slug_generator($name),
                    'google_id' => $google_id,
                    'password' => Hash::make('123456dummy'),
                    'activity_scope' => null,
                    'store_owner' => 0,
                    'status' => 0,
                ]);
            }

            // Generate a Sanctum token for the new user
            $token = $newUser->createToken('social_auth_token');
            $accessToken = $token->accessToken;
            $accessToken->expires_at = Carbon::now()->addMinutes((int)config('sanctum.expiration', 60));
            $accessToken->save();

            return redirect()->away($frontendUrl . '?' . http_build_query([
                    'success' => true,
                    'message' => __('auth.social.login'),
                    "token" => $token->plainTextToken,
                    'expires_at' => $accessToken->expires_at->format('Y-m-d H:i:s'),
                    'email_verified' => $newUser->email_verified,
                    'account_status' => $newUser->deactivated_at ? 'deactivated' : 'active',
                    'marketing_email' => $newUser->marketing_email,
                    'activity_notification' => $newUser->activity_notification,
                ]));
        }
    }

    private function handleAdminGoogleCallback(array $statePayload, $googleUser)
    {
        $locale = $this->adminGoogleAuth->normalizeLocale((string) ($statePayload['locale'] ?? 'tr'));

        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));
        $emailVerified = filter_var(
            data_get($googleUser->user, 'email_verified', false),
            FILTER_VALIDATE_BOOLEAN
        );

        if (!$emailVerified) {
            return $this->redirectToAdminGoogleCallback($locale, ['error' => 'email_not_verified']);
        }

        $admin = $this->adminGoogleAuth->findTargetAdmin($googleEmail);

        if (!$admin) {
            return $this->redirectToAdminGoogleCallback($locale, ['error' => 'not_authorized']);
        }

        $code = $this->adminGoogleAuth->createExchangeCode($admin, $googleEmail);

        return $this->redirectToAdminGoogleCallback($locale, ['code' => $code]);
    }

    public function exchangeAdminGoogleCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|size:80',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Google login code is invalid.',
            ], 422);
        }

        $admin = $this->adminGoogleAuth->consumeExchangeCode((string) $request->input('code'));

        if (!$admin) {
            return response()->json([
                'status' => false,
                'message' => 'Google login code expired or is not authorized.',
            ], 401);
        }

        $token = $admin->createToken('admin_google_auth_token');
        $accessToken = $token->accessToken;
        $accessToken->expires_at = Carbon::now()->addMinutes(1440);
        $accessToken->save();

        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.login_success'),
            'token' => $token->plainTextToken,
            'expires_at' => $accessToken->expires_at->format('Y-m-d H:i:s'),
            'email_verified' => $admin->hasVerifiedEmail(),
            'role' => $admin->getRoleNames()->first(),
        ]);
    }

    private function redirectToAdminGoogleCallback(string $locale, array $query)
    {
        $callbackUrl = rtrim((string) config('app.admin_url'), '/')
            . '/' . $this->adminGoogleAuth->normalizeLocale($locale)
            . '/admin/google/callback';

        return redirect()->away($callbackUrl . '?' . http_build_query($query));
    }

    private function adminGoogleRedirectUri(): string
    {
        $configuredRedirect = trim((string) config('admin_google_auth.redirect_uri', ''));

        return $configuredRedirect !== ''
            ? $configuredRedirect
            : (string) com_option_get('com_google_client_callback_url');
    }


    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|string|min:8|max:32',
            ]);
            if ($validator->fails()) {
                return response()->json($validator->errors());
            }

            $user = User::where('email', $request->email)
                ->where('activity_scope', 'system_level')
                ->where('status', 1)
                ->first();

            if (!$user) {
                return response()->json([
                    'status' => false,
                    'status_code' => 422,
                    'message' => 'User is not an admin!'
                ],422);
            }

            // Check if the user exists and if the password is correct
            if (!$user || !Hash::check($request->password, $user->password)) {
                return response()->json([
                    "status" => false,
                    "message" => __('messages.login_failed', ['name' => 'Admin']),
                    "token" => null,
                    "permissions" => [],
                ], 401);
            }

            // Check if the user's email is verified
            $email_verified = $user->hasVerifiedEmail();

            // Fetch permissions
            $user->rolePermissionsQuery()
                ->whereNull('parent_id')
                ->with('childrenRecursive')
                ->get();
            // Handle the "Remember Me" option
            $remember_me = $request->has('remember_me');

            // Set token expiration dynamically
            config(['sanctum.expiration' => $remember_me ? null : 1440]);

            $token = $user->createToken('auth_token');
            $accessToken = $token->accessToken;
            $accessToken->expires_at = Carbon::now()->addMinutes((int)1440);
            $accessToken->save();

           //  update firebase device token
            $user->update([
                'firebase_token' => $request->firebase_device_token,
            ]);
            // Build and return the response
            return response()->json([
                "status" => true,
                "status_code" => 200,
                "message" => __('messages.login_success'),
                "token" => $token->plainTextToken,
                'expires_at' => $accessToken->expires_at->format('Y-m-d H:i:s'),
                "email_verified" => $email_verified,
                "role" => $user->getRoleNames()->first(),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Return validation error response
            return response()->json([
                "status" => false,
                "status_code" => 422,
                "message" => __('messages.validation_failed', ['name' => 'Admin']),
                "errors" => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            // Handle other exceptions
            return response()->json([
                "status" => false,
                "status_code" => 500,
                "message" => __('messages.error'),
                "error" => $e->getMessage(),
            ], 500);
        }
    }

    public function refreshToken(Request $request)
    {
        $plainToken = $request->bearerToken();

        if (!$plainToken) {
            return response()->json([
                'status' => false,
                'message' => 'Access token missing.',
            ], 401);
        }

        $tokenId = explode('|', $plainToken)[0];

        $token = PersonalAccessToken::find($tokenId);

        if (!$token) {
            return response()->json([
                'status' => false,
                'message' => 'Token not found.',
            ], 404);
        }
        $user = $token->tokenable;

        if ($token->expires_at && Carbon::parse($token->expires_at)->lt(now())) {
            $token->delete();
            $newToken = $user->createToken('auth_token');
            $accessToken = $newToken->accessToken;
            $accessToken->expires_at = now()->addMinutes((int)1440);
            $accessToken->save();

            return response()->json([
                'status' => true,
                'message' => 'Token refreshed.',
                'token' => $newToken->plainTextToken,
                'expires_at' => $accessToken->expires_at?->format('Y-m-d H:i:s'),
                'new_expires_at' => $accessToken->expires_at?->format('Y-m-d H:i:s'),
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Token is still valid.',
            'token' => $plainToken,
            'expires_at' => $token->expires_at?->format('Y-m-d H:i:s'),
            'new_expires_at' => $token->expires_at?->format('Y-m-d H:i:s'),
        ]);
    }

    public function registerSeller(Request $request)
    {
        // Check if this is an admin-initiated registration
        $isAdminCreating = auth('sanctum')->check() && auth('sanctum')->user()->activity_scope === 'admin_level';

        $rules = [
            'first_name' => 'required|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:15',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|confirmed|min:8',
        ];

        $onboardingService = app(SellerOnboardingService::class);
        $deferBankInfo = filter_var($request->input('defer_bank_info', false), FILTER_VALIDATE_BOOLEAN);
        $companyType = (string) $request->input(
            'company_type',
            $request->input('business_type') === 'individual' ? 'bireysel' : 'limited'
        );
        $derivedBusinessType = $companyType === 'bireysel' ? 'individual' : 'company';

        // Application fields required only for public registration
        if (!$isAdminCreating) {
            $bankRule = $deferBankInfo ? 'nullable|string|max:255' : 'required|string|max:255';
            $ibanRule = $deferBankInfo ? 'nullable|string|max:50' : 'required|string|max:50';

            $rules = array_merge($rules, [
                'business_type' => 'nullable|in:individual,company',
                'company_type' => 'nullable|in:bireysel,sahis,limited,anonim,diger',
                'seller_role' => 'nullable|in:uretici,distributor,marka_sahibi,perakendeci',
                'company_name' => $derivedBusinessType === 'company' ? 'required|string|max:255' : 'nullable|string|max:255',
                'sector' => 'required|string|max:255',
                'category_ids' => 'nullable|array|max:20',
                'category_ids.*' => 'integer|min:1',
                'brands_summary' => 'nullable|string|max:500',
                'estimated_sku_count' => 'nullable|string|max:32',
                'sales_channels' => 'nullable|array|max:10',
                'sales_channels.*' => 'string|max:64',
                'tax_number' => 'required|string|max:50',
                'tax_office' => 'nullable|string|max:255',
                'brand_name' => 'nullable|string|max:255',
                'mersis_number' => 'nullable|string|max:50',
                'website_url' => 'nullable|url|max:255',
                'utm_source' => 'nullable|string|max:120',
                'utm_medium' => 'nullable|string|max:120',
                'utm_campaign' => 'nullable|string|max:120',
                'referral_code' => 'nullable|string|max:64',
                'application_details.address.city' => 'required|string|max:255',
                'application_details.address.district' => 'required|string|max:255',
                'application_details.address.address_line1' => 'required|string',
                'application_details.bank.bank_name' => $bankRule,
                'application_details.bank.account_holder' => $bankRule,
                'application_details.bank.iban' => $ibanRule,
                // KVKK ayrıştırma: Aydınlatma Metni ve Üye Sözleşmesi zorunlu;
                // açık rıza (consent_kvkk) ve ticari ileti (consent_marketing) isteğe bağlıdır.
                'consent_disclosure' => 'required|accepted',
                'consent_membership' => 'required|accepted',
                'consent_kvkk' => 'nullable|boolean',
                'consent_marketing' => 'nullable|boolean',
            ]);
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $normalizedTaxNumber = (string) $request->input('tax_number', '');
        $normalizedIban = null;
        if (!$isAdminCreating) {
            $taxCheck = $onboardingService->validateTaxOrIdentityNumber($normalizedTaxNumber, $companyType);
            if (!$taxCheck['valid']) {
                return response()->json(['tax_number' => [$taxCheck['message']]], 422);
            }
            $normalizedTaxNumber = $taxCheck['normalized'];

            $rawIban = (string) $request->input('application_details.bank.iban', '');
            if (trim($rawIban) !== '') {
                $ibanCheck = $onboardingService->validateTurkishIban($rawIban);
                if (!$ibanCheck['valid']) {
                    return response()->json(['application_details.bank.iban' => [$ibanCheck['message']]], 422);
                }
                $normalizedIban = $ibanCheck['normalized'];
            }
        }

        try {
            // By default role
            $roles = Role::where('available_for', 'store_level')->pluck('name');

            // When admin creates a seller
            if (isset($request->roles)) {
                $roles[] = isset($request->roles->value) ? $request->roles->value : $request->roles;
            }

            // Create the user — pending for public, active for admin-created
            $user = $this->repository->create([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'slug' => username_slug_generator($request->first_name, $request->last_name),
                'email' => $request->email,
                'phone' => $request->phone,
                'password' => Hash::make($request->password),
                'activity_scope' => 'store_level',
                'store_owner' => 1,
                'status' => $isAdminCreating ? 1 : 0,
            ]);

            // Assign roles to the user
            $user->assignRole($roles);

            // Create seller ID for the user
            $seller = StoreSeller::create(['user_id' => $user->id]);

            // Save seller ID in Users table
            $user->store_seller_id = $seller->id;
            $user->save();

            $createdApplication = null;
            // Save seller application details for public registration
            if (!$isAdminCreating) {
                $address = $request->input('application_details.address', []);
                $bank = $request->input('application_details.bank', []);
                $now = now();
                $trackingCode = $onboardingService->generateTrackingCode();

                $createdApplication = SellerApplication::create([
                    'tracking_code' => $trackingCode,
                    'user_id' => $user->id,
                    'business_type' => $request->input('business_type', $derivedBusinessType),
                    'company_type' => $companyType,
                    'seller_role' => $request->input('seller_role'),
                    'company_name' => $request->company_name ?: trim(($request->first_name ?? '') . ' ' . ($request->last_name ?? '')),
                    'brand_name' => $request->brand_name,
                    'brands_summary' => $request->input('brands_summary'),
                    'estimated_sku_count' => $request->input('estimated_sku_count'),
                    'sales_channels' => $request->input('sales_channels', []),
                    'sector' => $request->sector,
                    'category_ids' => array_values(array_unique(array_map('intval', (array) $request->input('category_ids', [])))),
                    'tax_office' => $request->tax_office,
                    'tax_number' => $normalizedTaxNumber,
                    'mersis_number' => $request->mersis_number,
                    'website_url' => $request->website_url,
                    'address_country' => $address['country'] ?? 'Türkiye',
                    'address_city' => $address['city'] ?? '',
                    'address_district' => $address['district'] ?? '',
                    'address_postal_code' => $address['postal_code'] ?? null,
                    'address_line1' => $address['address_line1'] ?? '',
                    'address_line2' => $address['address_line2'] ?? null,
                    'bank_name' => $bank['bank_name'] ?? null,
                    'bank_account_holder' => $bank['account_holder'] ?? null,
                    'bank_iban' => $normalizedIban,
                    'bank_account_number' => $bank['account_number'] ?? null,
                    'bank_branch_code' => $bank['branch_code'] ?? null,
                    'bank_swift_code' => $bank['swift_code'] ?? null,
                    'note' => $request->input('application_details.note'),
                    'utm_source' => $request->input('utm_source'),
                    'utm_medium' => $request->input('utm_medium'),
                    'utm_campaign' => $request->input('utm_campaign'),
                    'referral_code' => $request->input('referral_code'),
                    'status' => SellerApplication::STATUS_PENDING,
                    'consent_at' => $now,
                    'consent_disclosure_at' => $now,
                    'consent_membership_at' => $now,
                    'consent_kvkk_at' => $request->boolean('consent_kvkk') ? $now : null,
                    'consent_marketing_at' => $request->boolean('consent_marketing') ? $now : null,
                    'consent_ip' => $request->ip(),
                ]);

                $onboardingService->recordEvent(
                    $createdApplication,
                    'submitted',
                    null,
                    SellerApplication::STATUS_PENDING,
                    'Satıcı başvurusu alındı.',
                    $user->id,
                    'applicant',
                    false,
                    ['company_type' => $companyType, 'bank_deferred' => $deferBankInfo]
                );
            }

            // Send email notifications in background
            try {
                $seller_email = $user->email;
                $seller_phone = $user->phone;
                $seller_name = $user->full_name;
                $system_global_title = com_option_get('com_site_title');
                $system_global_email = com_option_get('com_site_email');

                if ($isAdminCreating) {
                    // Admin-created sellers: send welcome email to seller immediately
                    $email_template_seller = EmailTemplate::where('type', 'seller-register')->where('status', 1)->first();
                    if ($email_template_seller) {
                        $seller_subject = str_replace(["@name", "@site_name"], [$seller_name, $system_global_title], $email_template_seller->subject);
                        $seller_message = str_replace(["@name", "@site_name", "@email", "@phone"], [$seller_name, $system_global_title, $seller_email, $seller_phone], $email_template_seller->body);
                        dispatch(new SendDynamicEmailJob($seller_email, $seller_subject, $seller_message));
                    }
                }

                // Always notify admin about new seller (email + in-app notification)
                $email_template_admin = EmailTemplate::where('type', 'seller-register-for-admin')->where('status', 1)->first();
                if ($email_template_admin) {
                    $admin_subject = str_replace(["@name"], [$seller_name], $email_template_admin->subject);
                    $admin_message = str_replace(["@name", "@email", "@phone"], [$seller_name, $seller_email, $seller_phone], $email_template_admin->body);
                    dispatch(new SendDynamicEmailJob($system_global_email, $admin_subject, $admin_message));
                }

                // Send in-app notification to all admins
                if (!$isAdminCreating) {
                    $admins = User::role('Super Admin')->get();
                    foreach ($admins as $admin) {
                        \App\Models\UniversalNotification::create([
                            'notifiable_id' => $admin->id,
                            'title' => 'Yeni Satıcı Başvurusu',
                            'message' => $seller_name . ' yeni bir satıcı başvurusu yaptı. İncelemek için başvurular sayfasını kontrol edin.',
                            'data' => json_encode([
                                'type' => 'seller_application',
                                'url' => '/admin/seller/applications',
                                'user_name' => $seller_name,
                                'user_email' => $seller_email,
                            ]),
                            'notifiable_type' => 'admin',
                            'status' => 'unread',
                        ]);
                    }
                }
            } catch (\Exception $th) {
            }

            // Admin-created sellers get token and full response
            if ($isAdminCreating) {
                return response()->json([
                    "status" => true,
                    "status_code" => 200,
                    "message" => __('messages.registration_success', ['name' => 'Seller']),
                    "token" => $user->createToken('auth_token')->plainTextToken,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'email' => $user->email,
                    'email_verified' => $seller->user?->email_verified,
                    "email_verification_settings" => com_option_get('com_user_email_verification', null, false) ?? 'off',
                    'phone' => $user->phone,
                    "permissions" => $user->getPermissionNames(),
                    "role" => $user->getRoleNames(),
                    "store_owner" => $user->store_owner,
                    "store_seller_id" => $user->store_seller_id,
                    "stores" => json_decode($user->stores),
                    "next_stage" => "2"
                ]);
            }

            // Public registration — no token, application pending review
            return response()->json([
                "status" => true,
                "status_code" => 200,
                "message" => "Başvurunuz başarıyla alındı. Takip kodunuz ile durumunuzu izleyebilirsiniz.",
                "application_status" => "pending",
                "application_id" => $createdApplication?->id,
                "tracking_code" => $createdApplication?->tracking_code,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                "message" => __('messages.validation_failed', ['name' => 'Seller']),
                "errors" => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                "message" => __('messages.error'),
                "error" => $e->getMessage(),
            ], 500);
        }
    }

    public function me(Request $request)
    {
        return new UserResource(auth()->guard('api')->user());
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
            return $this->success(__('auth.logout'));
        }

        $plainToken = $request->bearerToken();
        if ($plainToken) {
            $tokenId = explode('|', $plainToken)[0];
            $token = PersonalAccessToken::find($tokenId);
            if ($token) {
                $token->delete();
            }
        }

        return $this->success(__('auth.logout'));
    }

    public function register(UserCreateRequest $request)
    {
        try {
            // Prevent unauthorized role assignment
            $notAllowedRoles = [UserRole::SUPER_ADMIN];

            if ((isset($request->roles->value) && in_array($request->roles->value, $notAllowedRoles)) ||
                (isset($request->roles) && in_array($request->roles, $notAllowedRoles))
            ) {
                throw new AuthorizationException(NOT_AUTHORIZED);
            }

            // Fetch roles available for customer-level
            $roles = Role::where('available_for', 'customer_level')->pluck('name');

            if (isset($request->roles)) {
                $roles[] = isset($request->roles->value) ? $request->roles->value : $request->roles;
            }

            // Create the user
            $user = $this->repository->create([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'slug' => username_slug_generator($request->first_name, $request->last_name),
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'status' => 1
            ]);

            // Assign roles to the user
            $user->assignRole($roles);

            // Return a successful response with the token and permissions
            return response()->json([
                "status" => true,
                "status_code" => 200,
                "message" => __('messages.registration_success', ['name' => 'Customer']),
                "token" => $user->createToken('auth_token')->plainTextToken,
                "permissions" => $user->getPermissionNames(),
                "role" => $user->getRoleNames()->first()
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Handle validation errors
            return response()->json([
                "status" => false,
                "status_code" => 422,
                "message" => __('messages.validation_failed', ['name' => 'Customer']),
                "errors" => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            // Handle unexpected errors
            return response()->json([
                "status" => false,
                "status_code" => 500,
                "message" => __('messages.error'),
                "error" => $e->getMessage(),
            ], 500);
        }
    }

    public function toggleUserStatus(Request $request)
    {
        $userToToggle = User::findOrFail($request->id);
        $user = $request->user();
        if ($user && $user->hasPermissionTo(UserRole::SUPER_ADMIN) && $user->id != $request->id) {
            $userToToggle->status = !$userToToggle->status;
            $userToToggle->save();

            return response()->json([
                'success' => true,
                'message' => 'User status updated successfully',
                'status' => $userToToggle->status
            ]);
        }
        throw new AuthorizationException(NOT_AUTHORIZED);
    }

    public function banUser(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && $user->hasPermissionTo(UserRole::SUPER_ADMIN) && $user->id != $request->id) {
                $banUser = User::find($request->id);
                $banUser->status = 0;
                $banUser->save();
                return $banUser;
            }
            throw new AuthorizationException(NOT_AUTHORIZED);
        } catch (Exception $th) {
            throw new AuthorizationException(SOMETHING_WENT_WRONG);
        }
    }

    public function activeUser(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && $user->hasPermissionTo(UserRole::SUPER_ADMIN) && $user->id != $request->id) {
                $activeUser = User::find($request->id);
                $activeUser->status = 1;
                $activeUser->save();
                return $activeUser;
            }
            throw new AuthorizationException(NOT_AUTHORIZED);
        } catch (Exception $th) {
            throw new AuthorizationException(SOMETHING_WENT_WRONG);
        }
    }


    public function forgetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json([
                "status" => false,
                "message" => $validator->errors()
            ], 422);
        }
        try {
            $result = $this->sendVerificationEmail($request->email);

            if (!$result) {
                return response()->json([
                    'status' => false,
                    'status_code' => 500,
                    'message' => __('messages.data_not_found')
                ], 404);
            }
            return response()->json(['status' => true, 'message' => 'Verification email sent.']);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    private function sendVerificationEmail(string $email)
    {
        $user = User::where('email', $email)->first();

        if (!$user) {
            return false;
        }

        try {
            $token = rand(100000, 999999);
            $user->email_verify_token = $token;
            $user->save();
            // Send email verification
            Mail::to($user->email)->send(new EmailVerificationMail($user));

            return true;
        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "status_code" => 500,
                "message" => $e->getMessage()
            ]);
        }
    }

    public function verifyToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email|max:255',
            'token' => 'required',
        ]);
        if ($validator->fails()) {
            return response()->json([
                "status" => false,
                "status_code" => 500,
                "message" => $validator->errors()
            ]);
        }

        $result = $this->verify_token($request->all());

        if (!$result) {
            return response()->json([
                'status' => false,
                'status_code' => 400,
                'message' => __('messages.token.invalid')
            ], 400);
        }

        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.token.verified')
        ]);
    }

    private function verify_token(array $data)
    {
        $user = User::where('email', $data['email'])
            ->where('email_verify_token', $data['token'])
            ->first();

        if (!$user) {
            return false;
        }

        try {
            return true;
        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "status_code" => 500,
                "message" => $e->getMessage()
            ]);
        }
    }

    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|confirmed',
            'token' => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                "status" => false,
                "status_code" => 422,
                "errors" => $validator->errors()
            ], 422);
        }

        $result = $this->reset_password($request->all());

        if (!$result) {
            return response()->json([
                'status' => false,
                'status_code' => 400,
                'message' => __('messages.token.invalid')
            ], 400);
        }

        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.password_update_successful')
        ]);
    }

    private function reset_password(array $data)
    {
        $user = User::where('email', $data['email'])
            ->where('email_verify_token', $data['token'])
            ->first();
        if (!$user) {
            return false;
        }
        try {
            $user->update([
                'password' => Hash::make($data['password']),
                'password_changed_at' => now(),
                'email_verify_token' => null
            ]);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function assignRole(Request $request)
    {
        $user = User::findOrFail($request->user_id);
        if (isset($request->roles)) {
            $user->syncRoles($request->roles);
        }
        return redirect()->route('users')->with('success', 'Role assign successfully!');
    }

    public function assignPermissions(Request $request)
    {
        $user = User::findOrFail($request->user_id);
        if (isset($request->permissions)) {
            $user->syncPermissions($request->permissions);
        }
        return response()->json([
            'success' => true,
            'message' => 'PermissionKey assign successfully!',
        ]);
    }

    public function userProfile()
    {
        try {
            $authUser = auth('sanctum')->user() ?? auth('api')->user();
            if (!$authUser) {
                return unauthorized_response();
            }

            $userId = $authUser->id;
            $user = User::findOrFail($userId);

            if ($user->isDeliveryman()) {
                $user = User::with('deliveryman')->findOrFail($userId);
                return response()->json(new DeliverymanDetailsResource($user));
            }

            return response()->json(new UserDetailsResource($user));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 404,
                'message' => __('messages.data_not_found'),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'message' => __('messages.something_went_wrong'),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function userProfileUpdate(Request $request)
    {
        try {
            $user = auth('sanctum')->user() ?? auth('api')->user();
            if (!$user) {
                return unauthorized_response();
            }

            $userId = $user->id;
            $user = User::findOrFail($userId);

            if ($user) {
                if ($user->isDeliveryman()) {
                    $uploadPath = 'uploads/deliveryman/verification';
                    $storedPaths = [];
                    foreach (['front', 'back'] as $side) {
                        $key = "identification_photo_{$side}";

                        if ($request->hasFile($key)) {
                            $file = $request->file($key);

                            // Optional: generate a unique and meaningful filename
                            $fileName = Str::uuid() . '_' . $side . '.' . $file->getClientOriginalExtension();

                            // Store and collect the relative path
                            $storedPaths[$key] = $file->storeAs($uploadPath, $fileName, 'public');
                        }
                    }
                    // Create the user
                    $user->update([
                        'first_name' => $request->first_name,
                        'last_name' => $request->last_name,
                        'slug' => username_slug_generator($request->first_name, $request->last_name),
                        'image' => $request->image,
                        'phone' => $request->phone,
                        'activity_scope' => 'delivery_level',
                        'store_owner' => 0,
                    ]);
                    $deliverymanDetails = DeliveryMan::where('user_id', $user->id);
                    $deliverymanDetails->update([
                        'vehicle_type_id' => $request->vehicle_type_id,
                        'area_id' => $request->area_id,
                        'identification_type' => $request->identification_type,
                        'identification_number' => $request->identification_number,
                        'identification_photo_front' => $storedPaths['identification_photo_front'] ?? null,
                        'identification_photo_back' => $storedPaths['identification_photo_back'] ?? null,
                    ]);
                    return response()->json([
                        'status' => true,
                        'status_code' => 200,
                        'message' => __('messages.update_success', ['name' => 'Deliveryman']),
                    ]);
                } else {
                    $user->update($request->only('first_name', 'last_name', 'phone', 'image', 'email'));

                    // Save KYC fields to seller_applications if provided
                    $kycFields = [
                        'business_type',
                        'company_name', 'brand_name', 'sector', 'tax_office', 'tax_number',
                        'mersis_number', 'website_url', 'address_country', 'address_city',
                        'address_district', 'address_postal_code', 'address_line1', 'address_line2',
                        'bank_name', 'bank_account_holder', 'bank_iban', 'bank_account_number',
                        'bank_branch_code', 'bank_swift_code',
                    ];
                    $kycData = $request->only($kycFields);
                    if (!empty(array_filter($kycData, fn($v) => $v !== null && $v !== ''))) {
                        $application = SellerApplication::where('user_id', $userId)->latest()->first();
                        if ($application) {
                            $application->update($kycData);
                        } else {
                            SellerApplication::create(array_merge($kycData, [
                                'user_id' => $userId,
                                'status' => SellerApplication::STATUS_PENDING,
                            ]));
                        }
                    }

                    return response()->json([
                        'status' => true,
                        'status_code' => 200,
                        'message' => __('messages.update_success', ['name' => 'User']),
                    ]);
                }

            } else {
                return response()->json([
                    'status' => true,
                    'status_code' => 500,
                    'message' => __('messages.update_failed'),
                ]);
            }
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 404,
                'message' => __('messages.data_not_found'),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'message' => __('messages.something_went_wrong'),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function userEmailUpdate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|unique:users,email',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }
        try {
            if (!auth()->guard('api')->user()) {
                return unauthorized_response();
            }
            $userId = auth('api')->id();
            $user = User::findOrFail($userId);
            if ($user) {
                $user->update($request->only('email'));
                return response()->json([
                    'status' => true,
                    'status_code' => 200,
                    'message' => __('messages.update_success', ['name' => 'User']),
                ]);
            } else {
                return response()->json([
                    'status' => true,
                    'status_code' => 500,
                    'message' => __('messages.update_failed'),
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'message' => __('messages.something_went_wrong'),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'old_password' => 'required|string',
            'new_password' => 'required|string|different:old_password',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // Check if user is authenticated
            if (!auth()->guard('api')->user()) {
                return unauthorized_response();
            }

            $userId = auth('api')->id();
            $user = User::findOrFail($userId);

            if (!Hash::check($request->old_password, $user->password)) {
                return response()->json([
                    'status' => false,
                    'status_code' => 401,
                    'message' => __('messages.old_password_invalid'),
                ], 401);
            }

            // Update the password with the new one
            $user->update([
                'password' => Hash::make($request->new_password),
            ]);

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.update_success', ['name' => 'Password']),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'message' => __('messages.something_went_wrong'),
                'error' => $e->getMessage(),
            ]);
        }

    }

    public function deactivateAccount()
    {
        if (!auth('api')->check()) {
            unauthorized_response();
        }
        $user = auth('api')->user();
        $user->update([
            'status' => 0,
            'deactivated_at' => now(),
        ]);
        $success = $user->currentAccessToken()->delete();
        if ($success) {
            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.account_deactivate_successful')
            ]);
        } else {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'message' => __('messages.account_deactivate_failed')
            ]);
        }
    }

    public function deleteAccount()
    {
        if (!auth('api')->check()) {
            unauthorized_response();
        }
        $user = auth('api')->user();
        $user->delete(); // Soft delete
        $success = $user->currentAccessToken()->delete();
        if ($success) {
            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.account_delete_successful')
            ]);
        } else {
            return response()->json([
                'status' => false,
                'status_code' => 500,
                'message' => __('messages.account_delete_failed')
            ]);
        }
    }

}
