<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use App\Models\User\User;
use App\Notifications\Customer\Profile\StatusChanged;

class UserStatusController extends Controller
{
    public function __construct(
        private \App\Services\ProfileRevisionService $profileRevisionService
    ) {
        // Middleware are set on the routes
    }

    /**
     * User status
     */
    public function verify(string $id)
    {
        try {
            // Get user
            $user = User::findOrFail($id);
            if(!$user->profile) {
                throw new \Exception("User ID " . $id . " does not have a profile");
            }

            // Check if user is already verified
            if($user->profile->status == 'verified') {
                throw new \Exception("This user is already verified");
            }

            DB::transaction(function () use ($user) {
                // Update profile
                $user->profile->status      = 'verified';
                $user->profile->reason      = null;
                $user->profile->revision_items = null;
                $user->profile->delete_by   = null;
                $user->profile->save();
            });

            StatusChanged::tell($user, StatusChanged::VERIFIED);

            // Log
            Log::info('User ID ' . $id . ' has been verified by Admin ID ' . auth()->user()->id);

            // Return
            return redirect()->back()->with('success', 'User ID ' . $id . ' has been verified.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function revision(string $id, \App\Http\Requests\Admin\SendBackForRevisionRequest $request)
    {
        try {
            // Get user
            $user = User::findOrFail($id);

            // Delegate to the service (eligibility + write + notify).
            $this->profileRevisionService->sendBackForRevision($user, $request->items, $request->reason);

            // Log
            Log::info('User ID ' . $id . ' has been sent back for revision by Admin ID ' . auth()->user()->id);

            // Return
            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been sent back for revision.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function verify_email(string $id)
    {
        try {
            // Get user
            $user = User::findOrFail($id);

            // Check if user is already verified
            if($user->email_verified_at != null) {
                throw new \Exception("This user's email is already verified");
            }

            // Update user
            DB::transaction(function () use ($user) {
                $user->email_verified_at   = now();
                $user->save();
            });

            // Log
            Log::info('User ID ' . $id . ' email has been verified by Admin ID ' . auth()->user()->id);

            // Return
            return redirect()->back()->with('success', 'User ID ' . $id . ' email has been verified.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function notify(string $id, Request $request)
    {
        
        try {
            $request->validate([
                'reason' => 'required|string|max:255'
            ]);
            
            // Get user
            $user = User::findOrFail($id);
            if(!$user->profile) {
                throw new Exception("User ID " . $id . " does not have a profile");
            }

            DB::transaction(function () use ($user, $request) {
                // Update profile
                $user->profile->reason = $request->reason;
                $user->profile->save();
            });

            // Send notification

            // Log
            Log::info('User ID ' . $id . ' has been notified by Admin ID ' . auth()->user()->id);

            // Return
            return redirect()->back()->with('success', 'Notification has been sent for User ID ' . $id . '.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function block(string $id, Request $request)
    {
        try {
            $request->validate([
                'reason' => 'required|string|max:255'
            ]);

            // Get user
            $user = User::findOrFail($id);
            if(!$user->profile) {
                throw new \Exception("User ID " . $id . " does not have a profile");
            }

            // Check if user is already blocked
            if($user->profile->status == 'blocked') {
                throw new \Exception("This user is already blocked");
            }

            DB::transaction(function () use ($user, $request) {
                // Update profile
                $user->profile->status      = 'blocked';
                $user->profile->reason      = $request->reason;
                $user->profile->delete_by   = now()->addDays(7);
                $user->profile->save();
            });

            StatusChanged::tell($user, StatusChanged::BLOCKED, $request->reason);

            // Log
            Log::info('User ID ' . $id . ' has been blocked by Admin ID ' . auth()->user()->id);

            // Return
            return redirect()->back()->with('success', 'User ID ' . $id . ' has been blocked.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function unblock(string $id, Request $request)
    {
        try {
            $request->validate([
                'reason' => 'required|string|max:255'
            ]);
            
            // Get user
            $user = User::findOrFail($id);
            if(!$user->profile) {
                throw new \Exception("User ID " . $id . " does not have a profile");
            }

            // Check if user is already blocked
            if($user->profile->status != 'blocked') {
                throw new \Exception("This user is not blocked");
            }

            DB::transaction(function () use ($user, $request) {
                // Update profile
                $user->profile->status      = 'pending';
                $user->profile->reason      = $request->reason;
                $user->profile->delete_by  = null;
                $user->profile->save();
            });

            StatusChanged::tell($user, StatusChanged::UNBLOCKED, $request->reason);

            // Log
            Log::info('User ID ' . $id . ' has been unblocked by Admin ID ' . auth()->user()->id);

            // Return
            return redirect()->back()->with('success', 'User ID ' . $id . ' has been unblocked.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    /**
     * Feature methods
     */
    public function enable_aggregator($id)
    {
        try {
            $user = User::findOrFail($id);
            if($user->profile->feature_aggregator) {
                throw new \Exception("User ID " . $id . " is already an aggregator");
            }

            DB::transaction(function () use ($user) {
                $user->profile->feature_aggregator = 1;
                $user->profile->save();
            });

            Log::info('User ID ' . $id . ' has been enabled as an aggregator by Admin ID ' . auth()->user()->id);

            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been enabled as an aggregator.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function disable_aggregator($id)
    {
        try {
            $user = User::findOrFail($id);
            if(!$user->profile->feature_aggregator) {
                throw new \Exception("User ID " . $id . " is not an aggregator");
            }

            DB::transaction(function () use ($user) {
                $user->profile->feature_aggregator = 0;
                $user->profile->save();
            });

            Log::info('User ID ' . $id . ' has been disabled as an aggregator by Admin ID ' . auth()->user()->id);

            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been disabled as an aggregator.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }
    
    public function enable_publishing($id)
    {
        try {
            $user = User::findOrFail($id);
            if($user->profile->feature_publishing) {
                throw new \Exception("User ID " . $id . " is already a publisher");
            }
            if($user->profile->is_company) {
                throw new \Exception("Company profiles cannot be publishers.");
            }

            DB::transaction(function () use ($user) {
                $user->profile->feature_publishing = 1;
                $user->profile->save();
            });

            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been enabled as a publisher.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function disable_publishing($id)
    {
        try {
            $user = User::findOrFail($id);
            if(!$user->profile->feature_publishing) {
                throw new \Exception("User ID " . $id . " is not a publisher");
            }

            DB::transaction(function () use ($user) {
                $user->profile->feature_publishing = 0;
                $user->profile->save();
            });

            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been disabled as a publisher.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function enable_mcn($id)
    {
        try {
            $user = User::findOrFail($id);
            if($user->profile->feature_mcn) {
                throw new \Exception("User ID " . $id . " is already an MCN");
            }

            DB::transaction(function () use ($user) {
                $user->profile->feature_mcn = 1;
                $user->profile->save();
            });

            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been enabled as an MCN.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function disable_mcn($id)
    {
        try {
            $user = User::findOrFail($id);
            if(!$user->profile->feature_mcn) {
                throw new \Exception("User ID " . $id . " is not an MCN");
            }

            DB::transaction(function () use ($user) {
                $user->profile->feature_mcn = 0;
                $user->profile->save();
            });
            
            return redirect()->route('admin.users.show', $id)->with('success', 'User ID ' . $id . ' has been disabled as an MCN.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.users.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }
    
}
