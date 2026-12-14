<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use App\Http\Controllers\Controller;
use App\Models\LogActivity;

class LogActivityController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $today = now()->toDateString();
        $weekStart = now()->startOfWeek()->toDateString();

        $activitySummary = [
            'today' => LogActivity::whereDate('created_at', $today)->count(),
            'this_week' => LogActivity::whereDate('created_at', '>=', $weekStart)->count(),
            'total' => LogActivity::count(),
            'attention' => LogActivity::whereIn('level', ['emergency', 'alert', 'critical', 'error', 'warning'])->count(),
        ];

        return view('admin.logactivity.index', compact('activitySummary'));
    }

    /** Empties the log, then writes down who did it. */
    public function clear()
    {
        $count = LogActivity::query()->delete();
        DB::table('logs')->insert(['level' => 'warning', 'message' => __(':n log entries deleted.', ['n' => $count]), 'userid' => current_user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('admin.logactivity.index')->with('status', __(':n log entries deleted.', ['n' => $count]));
    }

    /** A sentence a non-programmer understands; the technical text stays underneath. */
    private function plain(string $level, string $message): string
    {
        foreach ([
            '/headers already sent|Cannot modify header/i' => 'A page was not sent correctly: a file printed text too early.',
            '/SQLSTATE|QueryException/i' => 'The database could not read or save the data.',
            '/cURL error|timed? ?out|Connection (refused|reset)|Could not resolve/i' => 'An outside service did not answer in time.',
            '/Permission denied|failed to open stream/i' => 'The server could not open or save a file.',
            '/No space left/i' => 'The server storage is full.',
            '/Allowed memory size|Maximum execution time/i' => 'The job was too heavy for the server and stopped.',
            '/SMTP|Swift_|Symfony.Component.Mailer|mail/i' => 'An email could not be sent.',
        ] as $pattern => $sentence) {
            if (preg_match($pattern, $message)) {
                return __($sentence);
            }
        }

        return in_array(strtolower($level), ['info', 'notice', 'debug', 'warning'], true) || preg_match('/tidak|gagal|belum/i', $message)
            ? __($message)
            : __('A system error. Open the row for the technical details.');
    }

    public function show($id)
    {
        $log = LogActivity::find($id);
        try {
            return response()->json([
                'success' => true,
                'data' => $log->toArray()
            ], 200);

        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);

            return response()->json([
                'success' => false,
                'errors' => error_message($th)
            ], 500);
        }
    }

    public function get_data(Request $request)
    {
        try {
            // Get records with certain status
            $query = LogActivity::query();
            $recordsTotal = $query->count();

            // Searching
            $query = $query
                ->select(
                    'logs.id as id',
                    'logs.level as level',
                    'logs.message as message',
                    'logs.created_at as created_at',
                    DB::raw('COALESCE(users.name, "SYSTEM") as user_name'),
                    'logs.userid as user_id'
                )
                ->leftJoin('users', 'users.id', '=', 'logs.userid');
            if ($request->boolean('attention')) {
                $query->whereIn('level', ['emergency', 'alert', 'critical', 'error', 'warning']);
            }

            // Searching
            if ($search = $request->input('search.value')) {
                $query->where(function ($q) use ($search) {
                    $q->where('level', 'like', "%{$search}%");
                    $q->orWhere('message', 'like', "%{$search}%");
                    $q->orWhere('users.name', 'like', "%{$search}%");
                });
            }

            // Sorting
            $columns = ['level', 'message', 'user_name', 'created_at'];
            $orderColumn = $columns[(int) $request->input('order.0.column', 1)] ?? $columns[1];
            $orderDir = (strtolower((string) $request->input('order.0.dir')) === 'asc' ? 'asc' : 'desc');
            $query->orderBy($orderColumn, $orderDir);

            // Pagination
            $recordsFiltered = $query->count();

            $data = $query
                ->skip((int) $request->input('start', 0))
                ->take((int) $request->input('length', 10))
                ->get()
                ->each(fn ($row) => $row->plain = $this->plain((string) $row->level, (string) $row->message));

            return response()->json([
                "draw" => intval($request->input('draw')),
                "recordsTotal" => $recordsTotal,
                "recordsFiltered" => $recordsFiltered,
                "data" => $data,
            ], 200);
        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);

            return response()->json([
                'success' => false,
                'errors' => error_message($th)
            ], 500);
        }
    }
}
