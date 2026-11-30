<?php

namespace App\Http\Controllers;

use App\Support\SpreadsheetImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Owner only: upload the monthly workbook, see what would change, then apply it. */
class ImportController extends Controller
{
    private const DIR = 'imports';

    public function preview(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:20480']], ['file.max' => 'That file is bigger than 20 MB.']);
        $file = $request->file('file');
        if (! in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'xlsm'], true)) {
            return response()->json(['message' => 'Choose an Excel file (.xlsx or .xlsm). For an older .xls file, open it in Excel and save it as .xlsx first.'], 422);
        }
        try {
            $data = SpreadsheetImport::read($file->getRealPath());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if (! $data['nights']) {
            return response()->json(['message' => 'No nights found. The workbook needs month sheets named like “November 2026”, with the days across the top.'], 422);
        }

        $this->cleanup();
        $token = Str::random(32);
        Storage::disk('local')->put(self::DIR."/{$token}.json", json_encode(['nights' => $data['nights'], 'user' => $request->user()->id]));

        return response()->json(SpreadsheetImport::compare($data['nights']) + [
            'token' => $token, 'file' => $file->getClientOriginalName(),
            'sheets' => $data['sheets'], 'skipped' => $data['skipped'], 'unknown' => $data['unknown'],
            'from' => array_key_first($data['nights']), 'to' => array_key_last($data['nights']),
        ]);
    }

    public function apply(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'alpha_num', 'size:32'], 'dates' => ['present', 'array'], 'dates.*' => ['date_format:Y-m-d']]);
        $path = self::DIR."/{$data['token']}.json";
        $saved = Storage::disk('local')->exists($path) ? json_decode(Storage::disk('local')->get($path), true) : null;
        if (! $saved || ($saved['user'] ?? null) !== $request->user()->id) {
            return response()->json(['message' => 'This preview has expired. Upload the file again.'], 410);
        }
        $result = SpreadsheetImport::apply($saved['nights'], $data['dates'], $request->user()->name);
        Storage::disk('local')->delete($path);
        return response()->json($result);
    }

    /** Previews are kept for a day at most. */
    private function cleanup(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::DIR) as $f) if ($disk->lastModified($f) < now()->subDay()->getTimestamp()) $disk->delete($f);
    }
}
