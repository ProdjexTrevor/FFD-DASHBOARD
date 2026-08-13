<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WarrrantyStep;
use App\Support\TenantFeatures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ManualOnboardService
{
    /**
     * Create Customer + Vehicle + Deal + User and start warranty session.
     *
     * @param  array{
     *   first_name:string,last_name:string,email:string,phone:string,
     *   address:string,city:string,state:string,zip:string,
     *   vin:?string,year:int,make:string,model:string,trim?:?string,
     *   last_mileage:int,password:string,purchase_date?:?string
     * }  $data
     * @return array{vehicle:Vehicle,customer:Customer,user:User,redirect_url:string}
     */
    public function onboard(Tenant $tenant, array $data): array
    {
        if (! TenantFeatures::allowsManualOnboard($tenant)) {
            throw new InvalidArgumentException('Manual onboard is not enabled for this dealership.');
        }

        return DB::transaction(function () use ($tenant, $data) {
            $email = strtolower(trim($data['email']));
            $vin = $this->resolveVin($tenant, $data['vin'] ?? null);

            if (Vehicle::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('vin', $vin)->exists()) {
                throw new InvalidArgumentException('A vehicle with this VIN already exists for this dealership.');
            }

            if (User::where('email', $email)->exists()) {
                throw new InvalidArgumentException('An account with this email already exists. Please log in instead.');
            }

            $customerNumber = 'MANUAL-'.strtoupper(Str::random(10));

            $customer = Customer::create([
                'tenant_id' => $tenant->id,
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => $email,
                'phone' => $data['phone'],
                'address' => $data['address'],
                'city' => $data['city'],
                'state' => $data['state'],
                'zip' => $data['zip'],
                'customer_number' => $customerNumber,
            ]);

            $purchaseDate = $data['purchase_date'] ?? now()->format('Y-m-d');

            $vehicle = Vehicle::create([
                'tenant_id' => $tenant->id,
                'customer_id' => $customer->id,
                'vin' => $vin,
                'year' => (int) $data['year'],
                'make' => $data['make'],
                'model' => $data['model'],
                'trim' => $data['trim'] ?? null,
                'purchase_date' => $purchaseDate,
                'last_mileage' => (int) $data['last_mileage'],
                'status' => 'new',
                'inspection_required' => false,
            ]);

            Deal::create([
                'tenant_id' => $tenant->id,
                'vin' => $vin,
                'deal_number' => 'MANUAL-'.$vehicle->id,
                'deal_date' => $purchaseDate,
                'customer_number' => $customerNumber,
                'response' => json_encode([
                    'source' => 'manual_onboard',
                    'partner_assignment_required' => true,
                    'created_at' => now()->toIso8601String(),
                ]),
            ]);

            $user = User::create([
                'email' => $email,
                'password' => Hash::make($data['password']),
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'phone' => $data['phone'],
            ]);

            if (method_exists($user, 'assignRole')) {
                $user->assignRole('user');
            }

            WarrrantyStep::updateOrCreate(
                [
                    'vehicle_id' => $vehicle->id,
                    'customer_id' => $customer->id,
                    'user_id' => $user->id,
                    'step' => 1,
                ],
                [
                    'step' => 1,
                    'submitted_information' => json_encode([
                        'vin' => $vin,
                        'source' => 'manual_onboard',
                    ]),
                ]
            );

            Auth::login($user);
            Session::regenerate();
            Session::put('current_application_vin', $vin);

            $mapping = config('app.pages_url_mapping', []);
            $keys = array_keys($mapping);
            $step = $keys[1] ?? 'vin-details';

            return [
                'vehicle' => $vehicle,
                'customer' => $customer,
                'user' => $user,
                'redirect_url' => '/'.$tenant->domain.'/warranty/'.$step,
            ];
        });
    }

    protected function resolveVin(Tenant $tenant, ?string $vin): string
    {
        $vin = strtoupper(trim((string) $vin));
        if ($vin !== '' && strlen($vin) === 17 && ctype_alnum($vin)) {
            return $vin;
        }

        // Unique 17-char placeholder so existing wizard validators (size:17) keep working.
        $base = 'MANUAL'.str_pad((string) $tenant->id, 2, '0', STR_PAD_LEFT);
        $suffix = strtoupper(Str::random(17 - strlen($base)));

        return substr($base.$suffix, 0, 17);
    }
}
