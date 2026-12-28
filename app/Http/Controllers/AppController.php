<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Night;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Support\Books;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class AppController extends Controller
{
    public function index()
    {
        return view('app', ['business' => config('books.business_name')]);
    }

    /** Everything the signed-in person is allowed to see, in one call. */
    public function bootstrap(Request $request)
    {
        $user = $request->user();
        if (! $user || ! $user->active) {
            return response()->json(['me' => null, 'config' => $this->publicConfig(), 'today' => Books::today()]);
        }
        $today = Books::today();

        $q = Night::with(['sales', 'expenses']);
        if ($user->isStaff()) {
            // Staff see the nights they entered, plus tonight.
            $q->where(fn ($w) => $w->where('entered_by_id', $user->id)->orWhereDate('date', $today));
        }
        $nights = $q->orderBy('date')->get()->mapWithKeys(fn ($n) => [$n->dateString() => $n->toApp()]);

        $out = [
            'me' => $user->toPublic(),
            'today' => $today,
            'config' => $this->publicConfig(),
            'nights' => $nights->isEmpty() ? new \stdClass() : $nights,
            'firstDate' => Night::min('date'),
            // Tonight's opening float carries over from the last night: its cash count, or what should have been in the till if it wasn't counted.
            'lastCount' => self::lastClose($today),
            // The last cash count before tonight: tonight's opening float is set to it.
            'prevCount' => ($pc = Night::whereDate('date', '<', $today)->whereNotNull('counted')->orderByDesc('date')->first(['date', 'counted'])) ? ['date' => $pc->dateString(), 'amt' => (float) $pc->counted] : null,
        ];
        if ($user->canManage()) {
            $out['activity'] = Activity::latest('id')->limit(30)->get()->map->toApp()->values();
        }
        // Salaries and profit figures are for the owner only.
        if ($user->isOwner()) {
            $out['payroll'] = PayrollPeriod::with('lines')->latest('start_date')->first()?->toApp();
            Books::forgetPayrollCosts(); $out['payCosts'] = Books::payrollCosts();
            $out['pendingUpdates'] = count(self::pendingMigrations());
            $out['users'] = User::orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'manager' THEN 1 ELSE 2 END")->orderBy('name')->get()->map->toPublic()->values();
        }
        return response()->json($out);
    }

    /** Cash in the till at the end of the last night before $date: counted, else what should have been there. */
    public static function lastClose(string $date): ?float
    {
        $n = Night::with(['sales', 'expenses'])->whereDate('date', '<', $date)
            ->where(fn ($q) => config('books.cash_working') ? $q->whereNotNull('counted')->orWhereNotNull('opening_float') : $q->whereNotNull('counted'))
            ->orderByDesc('date')->first();
        if (! $n) return null;
        if ($n->counted !== null) return (float) $n->counted;
        if (! config('books.cash_working')) return null;
        $e = Books::calc($n)['expected'];
        return $e === null ? null : round($e, 2);
    }

    /** Database changes shipped with the code but not yet applied. */
    public static function pendingMigrations(): array
    {
        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) return [];
            $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));
            return array_values(array_diff($files, $migrator->getRepository()->getRan()));
        } catch (\Throwable) {
            return [];
        }
    }

    /** Owner only: apply pending database changes after a new version is uploaded. */
    public function applyUpdates(Request $request)
    {
        $pending = self::pendingMigrations();
        if (! $pending) return response()->json(['ok' => true, 'applied' => 0]);
        Artisan::call('migrate', ['--force' => true]);
        Activity::log($request->user()->name, 'applied a database update');
        return response()->json(['ok' => true, 'applied' => count($pending)]);
    }

    /**
     * Who approves the night, from the real logins: only owners approve, so it is the owner's name
     * ("Ron or Lonnie" when there are two). The .env names are only a fallback.
     */
    private function people(): array
    {
        $active = User::where('active', true)->orderBy('id')->get(['name', 'role']);
        $owners = $active->where('role', 'owner')->pluck('name')->values();
        $managers = $active->where('role', 'manager')->pluck('name')->values();
        $owner = $owners->count() === 1 ? $owners[0] : ($owners->count() > 1 ? 'the owner' : config('books.owner_name'));
        $approver = match (true) {
            $owners->count() === 0 => config('books.owner_name'),
            $owners->count() <= 3 => $owners->count() === 1 ? $owners[0] : $owners->slice(0, -1)->implode(', ').' or '.$owners->last(),
            default => 'the owner',
        };
        return [$owner, $approver];
    }

    private function publicConfig(): array
    {
        $list = fn ($k) => collect(config("books.$k"))->map(fn ($v, $key) => ['k' => $key] + $v)->values();
        try { [$owner, $approver] = $this->people(); } catch (\Throwable) { [$owner, $approver] = [config('books.owner_name'), config('books.manager_name')]; }
        return [
            'app' => config('books.app_name'),
            'business' => config('books.business_name'),
            'owner' => $owner,
            'manager' => $approver,
            'income' => $list('income'),
            'expenses' => $list('expenses'),
            'paid' => config('books.paid_from'),
            'commRate' => config('books.commission_rate'),
            'commFrom' => config('books.commission_from'),
            'drinkPrice' => config('books.drink_price'),
            'receiptFlag' => config('books.receipt_flag_amount'),
            'topup' => (bool) config('books.float_topup'),
            'cashWorking' => (bool) config('books.cash_working'),
        ];
    }
}
