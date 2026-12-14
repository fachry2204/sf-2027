<?php

namespace App\Http\Controllers\Admin\Publishing;

use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use App\Http\Controllers\Controller;

use App\Http\Requests\Admin\CreateContractRequest;

use App\Models\Contract;
use App\Models\Publishing\Publishing;
use App\Models\User\User;
use App\Models\User\Profile;

use App\Services\FileService;
use App\Services\ContractService;

class ContractController extends Controller
{
    protected $service;

    public function __construct(ContractService $service)
    {
        $this->service = $service;
    }

    public function index()
    {
        $profiles = Profile::all();

        return view('admin.publishing.contract.index', compact('profiles'));
    }

    public function store(CreateContractRequest $request)
    {
        // Get contract
        $context = [];

        try {
            $data = $request->only([
                'profileid',
                'number',
                'month',
                'year',
                'type',
            ]);

            // Create contract
            $result = $this->service->store($data);

            // An already-signed copy may be attached at creation. The form
            // offers the field, so it has to be carried; the generated PDF
            // stays available either way.
            if ($request->hasFile('pdf')) {
                $this->service->upload($result, ['file' => $request->file('pdf')]);
            }

            // if the callback returns an Eloquent model, add its id
            if ($result instanceof \Illuminate\Database\Eloquent\Model) {
                $context['model_id'] = $result->getKey();
                $context['model_type'] = get_class($result);
            }

            // Log success
            Log::info('Contract created by admin.', $context);

            return redirect()->back()->with('success', 'Contract created by admin.');
        } catch (\Throwable $th) {

            // Add error message and stack trace
            $context['message'] = $th->getMessage();
            $context['stack'] = $th->getTraceAsString();

            // Log error
            Log::error('Failed to create contract by admin.', $context);

            return redirect()->back()->withInput()->withErrors(error_message($th));
        }
    }

    public function view(int $id)
    {
        // Get contract
        $contract = Contract::findOrFail($id);

        try {
            // Generate PDF and return
            return ContractService::generatePublishingContractPdf($contract);
        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            abort(500, error_message($th));
        }
    }

    public function view_uploaded(int $id)
    {
        // Get contract
        $contract = Contract::findOrFail($id);

        try {
            return $this->service->show($contract);
        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            abort(500, error_message($th));
        }
    }

    public function upload(int $id, Request $request)
    {
        // Get contract
        $contract = Contract::findOrFail($id);
        $context = [];

        try {
            $data = $request->only([
                'file',
            ]);

            // Upload contract
            $result = $this->service->upload($contract, $data);

            // if the callback returns an Eloquent model, add its id
            if ($result instanceof \Illuminate\Database\Eloquent\Model) {
                $context['model_id'] = $result->getKey();
                $context['model_type'] = get_class($result);
            }

            // Log success
            Log::info('Publishing contract PDF uploaded by admin.', $context);

            return redirect()->back()->with('success', 'Publishing contract PDF uploaded by admin.');
        } catch (\Throwable $th) {

            // Add error message and stack trace
            $context['message'] = $th->getMessage();
            $context['stack'] = $th->getTraceAsString();

            // Log error
            Log::error('Failed to upload contract by admin.', $context);

            return redirect()->back()->withInput()->withErrors(error_message($th));
        }
    }

    public function delete_pdf($id)
    {
        // Get publishing
        $contract = Contract::findOrFail($id);
        $context = [];

        try {
            $result = $this->service->deletePdf($contract);

            // if the callback returns an Eloquent model, add its id
            if ($result instanceof \Illuminate\Database\Eloquent\Model) {
                $context['model_id'] = $result->getKey();
                $context['model_type'] = get_class($result);
            }

            // Log success
            Log::info('Publishing PDF deleted.', $context);

            return redirect()->back()->with('success', 'Publishing contract PDF deleted.');
        } catch (\Throwable $th) {

            // Add error message and stack trace
            $context['message'] = $th->getMessage();
            $context['stack'] = $th->getTraceAsString();

            // Log error
            Log::error('Failed to delete publishing contract PDF.', $context);

            return redirect()->back()->withInput()->withErrors(error_message($th));
        }
    }

    public function destroy(int $id)
    {
        // Get contract
        $contract = Contract::findOrFail($id);
        $context = [
            'model_id' => $id,
            'model_type' => get_class($contract)
        ];

        try {

            // Delete contract
            $result = $this->service->destroy($contract);

            // if the callback returns an Eloquent model, add its id
            if ($result instanceof \Illuminate\Database\Eloquent\Model) {
                $context['model_id'] = $result->getKey();
                $context['model_type'] = get_class($result);
            }

            // Log success
            Log::info('Contract deleted by admin.', $context);

            return redirect()->back()->with('success', 'Contract deleted by admin.');
        } catch (\Throwable $th) {

            // Add error message and stack trace
            $context['message'] = $th->getMessage();
            $context['stack'] = $th->getTraceAsString();

            // Log error
            Log::error('Failed to delete contract by admin.', $context);

            return redirect()->back()->withInput()->withErrors(error_message($th));
        }
    }

    /**
     * AJAX
     */
    public function get_data(Request $request)
    {
        try {
            // Searching
            $query = Contract::where('type', 'publishing')
                ->select(
                    'contracts.id as id',
                    'contracts.created_at as created_at',
                    'contracts.type as type',
                    'contracts.number as number',
                    'contracts.month as month',
                    'contracts.year as year',
                    'contracts.sort as sort',
                    'contracts.docnum as docnum',
                    DB::raw("CONCAT_WS(' ', user_profiles.firstname, user_profiles.lastname) AS fullname"),
                )
                ->leftJoin('user_profiles', 'user_profiles.id', 'contracts.profileid');

            $recordsTotal = $query->get()->count();

            // Searching
            if ($search = $request->input('search.value')) {
                $query->where(function ($q) use ($search) {
                    $q->where('number', 'like', "%{$search}%");
                    $q->orWhere('month', 'like', "%{$search}%");
                    $q->orWhere('year', 'like', "%{$search}%");
                    $q->orWhere('docnum', 'like', "%{$search}%");
                    $q->orWhereRaw("CONCAT_WS(' ', user_profiles.firstname, user_profiles.lastname) LIKE ?", ["%{$search}%"]);
                });
            }

            // Sorting
            $columns = ['fullname', 'sort', 'created_at'];
            $orderColumn = $columns[(int) $request->input('order.0.column', 1)] ?? $columns[1];
            $orderDir = (strtolower((string) $request->input('order.0.dir')) === 'asc' ? 'asc' : 'desc');
            $query->orderBy($orderColumn, $orderDir);

            // Pagination
            $recordsFiltered = $query->get()->count();

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);
            $data = $query
                ->skip($start)
                ->take($length)
                ->get();

            $data->transform(function ($item) {
                $contract = Contract::with(['owner', 'file'])->find($item->id);
                $item->file = (bool) $contract->file;
                $item->title = $contract->owner instanceof Publishing ? $contract->owner->title : $contract->owner?->publishing?->title;
                $item->requestid = $contract->owner instanceof Publishing ? $contract->owner->id : $contract->owner?->publishing?->id;
                $item->songwriter = $contract->owner instanceof Publishing ? $contract->owner->requestor?->full_name : $contract->owner?->full_name;

                return $item;
            });

            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
            ], 200);
        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);

            return response()->json([
                'success' => false,
                'errors' => error_message($th)
            ], 500);
        }
    }

    /**
     * Users with publishing enabled and the agreement raised against their
     * profile — the publishing counterpart of the aggregator Per User tab.
     *
     * Only profile-owned contracts join here. A contract owned by a request or
     * a signee belongs to that request, not to the user as a whole, and would
     * put one row per request against every name.
     */
    public function get_data_per_user(Request $request)
    {
        try {
            $query = Profile::where('feature_publishing', 1)
                ->leftJoin('contracts', function ($join) {
                    $join->on('contracts.profileid', '=', 'user_profiles.id')
                        ->where('contracts.type', '=', 'publishing')
                        ->where('contracts.owner_type', '=', Profile::class);
                });

            $recordsTotal = $query->get()->count();

            $query = $query
                ->select(
                    'contracts.id as id',
                    'contracts.created_at as created_at',
                    'contracts.type as type',
                    'contracts.number as number',
                    'contracts.month as month',
                    'contracts.year as year',
                    'contracts.sort as sort',
                    'contracts.docnum as docnum',
                    'user_profiles.firstname as firstname',
                    'user_profiles.lastname as lastname',
                    DB::raw("CONCAT_WS(' ', user_profiles.firstname, user_profiles.lastname) AS fullname")
                );

            // Searching
            if ($search = $request->input('search.value')) {
                $query->where(function ($q) use ($search) {
                    $q->where('number', 'like', "%{$search}%");
                    $q->orWhere('month', 'like', "%{$search}%");
                    $q->orWhere('year', 'like', "%{$search}%");
                    $q->orWhere('docnum', 'like', "%{$search}%");
                    $q->orWhereRaw("CONCAT_WS(' ', user_profiles.firstname, user_profiles.lastname) LIKE ?", ["%{$search}%"]);
                });
            }

            // Sorting
            $columns = ['fullname', 'sort', 'created_at'];
            $orderColumn = $columns[(int) $request->input('order.0.column', 1)] ?? $columns[1];
            $orderDir = (strtolower((string) $request->input('order.0.dir')) === 'asc' ? 'asc' : 'desc');
            $query->orderBy($orderColumn, $orderDir);

            // Pagination
            $recordsFiltered = $query->get()->count();

            $data = $query
                ->skip((int) $request->input('start', 0))
                ->take((int) $request->input('length', 10))
                ->get();

            $data->transform(function ($item) {
                $contract = Contract::find($item->id);

                if ($contract) {
                    $item->file = (bool) $contract->file;
                }

                return $item;
            });

            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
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
