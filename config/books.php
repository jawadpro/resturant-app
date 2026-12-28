<?php

/**
 * Inserts $add after the line $after, keeping the order of the list. Used for a bar's own expense lines.
 */
$insertAfter = function (array $list, string $after, array $add): array {
    $out = [];
    foreach ($list as $k => $v) { $out[$k] = $v; if ($k === $after) $out += $add; }
    return $out;
};

$expenses = [
    'alcohol' => ['en' => 'Alcohol & bar stock', 'th' => 'สุราและของใช้บาร์'],
    'food' => ['en' => 'Kitchen food', 'th' => 'วัตถุดิบอาหาร'],
    'thaifood' => ['en' => 'Thai food (Beer)', 'th' => 'อาหารไทย (เบียร์)'],
    'ice' => ['en' => 'Ice', 'th' => 'น้ำแข็ง'],
    'staffcomm' => ['en' => 'Staff commission', 'th' => 'ค่าคอมมิชชั่นพนักงาน'],
    'hostcomm' => ['en' => 'Staff host commission', 'th' => 'ค่าคอมพนักงานออก'],
    'bottlecomm' => ['en' => 'Bottle commission', 'th' => 'ค่าคอมขายขวด'],
    'salaries' => ['en' => 'Salaries', 'th' => 'เงินเดือน'],
    'advance' => ['en' => 'Staff advance', 'th' => 'เบิกเงินล่วงหน้า', 'group' => 'advance'],
    'stafffood' => ['en' => 'Staff food', 'th' => 'อาหารพนักงาน'],
    'utilities' => ['en' => 'Electricity & water', 'th' => 'ค่าไฟ / ค่าน้ำ'],
    'internet' => ['en' => 'Internet', 'th' => 'ค่าอินเทอร์เน็ต'],
    'rent' => ['en' => 'Rent', 'th' => 'ค่าเช่า'],
    'security' => ['en' => 'Police / security', 'th' => 'ตำรวจ / รักษาความปลอดภัย'],
    'maint' => ['en' => 'Repairs & cleaning', 'th' => 'ซ่อมบำรุง / ทำความสะอาด'],
    'kitchenware' => ['en' => 'Kitchenware', 'th' => 'อุปกรณ์ครัว'],
    'barware' => ['en' => 'Barware', 'th' => 'อุปกรณ์บาร์'],
    'discounts' => ['en' => 'Discounts', 'th' => 'ส่วนลด'],
    'promo' => ['en' => 'Promotions', 'th' => 'โปรโมชั่น'],
    'office' => ['en' => 'Office, taxi & fuel', 'th' => 'สำนักงาน / แท็กซี่'],
    'accounting' => ['en' => 'Accounting', 'th' => 'ค่าทำบัญชี'],
    'visa' => ['en' => 'Visa & immigration fees', 'th' => 'ค่าวีซ่าและตรวจคนเข้าเมือง'],
    'roomcost' => ['en' => 'Room costs', 'th' => 'ค่าใช้จ่ายห้องพัก'],
    'othercost' => ['en' => 'Other costs', 'th' => 'ค่าใช้จ่ายอื่นๆ'],
    'capex' => ['en' => 'Refurbishment', 'th' => 'ปรับปรุงร้าน', 'group' => 'capital'],
];

// BOOKS_EXPENSE_SET=detailed (set in a bar's .env) splits some combined lines and adds a few more.
// The old combined lines stay for past nights ('legacy': hidden when entering new nights).
// Both bars: Repairs and Cleaning are separate lines. The old combined line stays for past nights.
$expenses['maint'] = ['en' => $expenses['maint']['en'].' (old)', 'th' => $expenses['maint']['th'], 'legacy' => true];
$expenses = $insertAfter($expenses, 'maint', [
    'repairs' => ['en' => 'Repairs', 'th' => 'ค่าซ่อมบำรุง'],
    'cleaning' => ['en' => 'Cleaning', 'th' => 'ค่าทำความสะอาด'],
]);

if (env('BOOKS_EXPENSE_SET') === 'detailed') {
    $old = fn (string $k) => ['en' => $expenses[$k]['en'].' (old)', 'th' => $expenses[$k]['th'], 'legacy' => true];
    $expenses['utilities'] = $old('utilities');
    $expenses['office'] = $old('office');
    $expenses['discounts'] = ['en' => 'Diners discounts', 'th' => 'ส่วนลดลูกค้า'];
    $expenses = $insertAfter($expenses, 'utilities', [
        'electricity' => ['en' => 'Electricity', 'th' => 'ค่าไฟ'],
        'water' => ['en' => 'Water', 'th' => 'ค่าน้ำ'],
        'gas' => ['en' => 'Gas', 'th' => 'ค่าแก๊ส'],
    ]);
    $expenses = $insertAfter($expenses, 'discounts', [
        'grabdisc' => ['en' => 'Grab discounts', 'th' => 'ส่วนลด Grab'],
        'ownerdisc' => ['en' => 'Owners discounts', 'th' => 'ส่วนลดเจ้าของ'],
    ]);
    $expenses = $insertAfter($expenses, 'promo', [
        'pr' => ['en' => 'Public relations', 'th' => 'ประชาสัมพันธ์'],
    ]);
    $expenses = $insertAfter($expenses, 'office', [
        'officesupplies' => ['en' => 'Office supplies', 'th' => 'อุปกรณ์สำนักงาน'],
        'taxifuel' => ['en' => 'Taxi and fuel', 'th' => 'ค่าแท็กซี่และน้ำมัน'],
    ]);
}

// BOOKS_COMMISSION_INCOME=true (on for MFD): staff drinks go into Bar sales at their real price and each drink's
// ฿60 commission is its own income line, "Staff commissions". The Staff commission expense is the same amount.
// The old "Staff drink sales" line (commission = 37.5% of it) stays for nights entered before the change.
$income = [
    'food' => ['en' => 'Food sales', 'th' => 'ยอดขายอาหาร'],
    'bar' => ['en' => 'Bar sales', 'th' => 'ขายสุรา'],
    'staff' => ['en' => 'Staff drink sales', 'th' => 'ยอดขายเครื่องดื่มพนักงาน'],
    'away' => ['en' => 'Staff away fees', 'th' => 'ค่าออกพนักงาน'],
    'rooms' => ['en' => 'Room rental', 'th' => 'ค่าเช่าห้อง'],
    'other' => ['en' => 'Other income', 'th' => 'รายได้อื่นๆ'],
];
$commIncome = filter_var(env('BOOKS_COMMISSION_INCOME', env('BOOKS_EXPENSE_SET') === 'detailed'), FILTER_VALIDATE_BOOLEAN);
if ($commIncome) {
    $income['staff'] = ['en' => 'Staff drink sales (old)', 'th' => $income['staff']['th'], 'legacy' => true];
    $income = $insertAfter($income, 'bar', ['staffcomm' => ['en' => 'Staff commissions', 'th' => 'ค่าคอมมิชชั่นพนักงาน']]);
}

// Who paid an expense. On MFD each owner has their own option ("Paid by Ron", "Paid by Lonnie") so the bar knows
// how much it owes each of them; the old shared "Paid by owner" stays for lines entered before. BOOKS_OWNER_PAYERS sets the names.
$paidFrom = [
    'till' => ['en' => 'Till cash', 'th' => 'เงินสดในลิ้นชัก'],
    'bank' => ['en' => 'Bank transfer', 'th' => 'โอนธนาคาร'],
    'owner' => ['en' => 'Paid by owner', 'th' => 'เจ้าของจ่าย'],
];
$payers = array_values(array_filter(array_map('trim', explode(',', (string) env('BOOKS_OWNER_PAYERS', env('BOOKS_EXPENSE_SET') === 'detailed' ? 'Ron,Lonnie' : '')))));
if ($payers) {
    $paidFrom['owner'] = ['en' => 'Paid by owner (old)', 'th' => 'เจ้าของจ่าย (เดิม)', 'legacy' => true, 'owner' => true];
    foreach ($payers as $p) {
        $paidFrom['owner_'.strtolower(preg_replace('/[^A-Za-z0-9]/', '', $p))] = ['en' => "Paid by $p", 'th' => "$p จ่าย", 'owner' => true, 'who' => $p];
    }
}

// Business rules for the books app. Category keys are stored in the database; change labels freely,
// but do not rename keys once there is data.
return [
    // Set these in .env on the server; the defaults keep the public code free of client details.
    'app_name' => env('BOOKS_APP_NAME', 'MFD Books'),
    'file_prefix' => env('BOOKS_FILE_PREFIX', 'MFD'),
    'business_name' => env('BOOKS_BUSINESS_NAME', 'The Restaurant'),
    'owner_name' => env('BOOKS_OWNER_NAME', 'the owner'),
    'manager_name' => env('BOOKS_MANAGER_NAME', 'the manager'),

    // One-time setup page (/install). Set a long random value to enable it; remove it afterwards.
    'install_token' => env('INSTALL_TOKEN', ''),

    // The bar's night runs past midnight: before this hour (local time) still counts as the previous night.
    'timezone' => env('BOOKS_TIMEZONE', 'Asia/Bangkok'),
    'cutoff_hour' => (int) env('BOOKS_CUTOFF_HOUR', 6),

    // Staff drink commission: 37.5% of staff drink sales (฿60 on each ฿160 drink).
    // With the commission income line: the commission expense equals "Staff commissions" (฿60 a drink).
    'commission_from' => $commIncome ? 'staffcomm' : 'staff',
    'commission_rate' => $commIncome ? 1.0 : (float) env('BOOKS_COMMISSION_RATE', 0.375),
    'drink_price' => $commIncome ? (int) env('BOOKS_COMMISSION_PER_DRINK', 60) : (int) env('BOOKS_DRINK_PRICE', 160),

    // An expense at or above this amount without a receipt photo is flagged for the manager.
    'receipt_flag_amount' => 500,

    'income' => $income,

    // group: null = running cost (in profit & loss), 'advance' = staff advance (a salary cost when paid; payroll then counts pay less the advance), 'capital' = refurbishment.
    'expense_set' => env('BOOKS_EXPENSE_SET', 'standard'),
    // "Cash added to the till" line on the cash count (on for MFD; set BOOKS_FLOAT_TOPUP=true to turn on elsewhere).
    // Steps 2 and 4 show their working (cash sales, cash paid out, banked, added), and the opening float falls back to
    // last night's expected till. On for both bars; BOOKS_CASH_WORKING=false turns it off.
    'cash_working' => filter_var(env('BOOKS_CASH_WORKING', true), FILTER_VALIDATE_BOOLEAN),
    'float_topup' => filter_var(env('BOOKS_FLOAT_TOPUP', env('BOOKS_EXPENSE_SET') === 'detailed'), FILTER_VALIDATE_BOOLEAN),
    'expenses' => $expenses,

    'paid_from' => $paidFrom,
];
