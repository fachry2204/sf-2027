<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateAdminRequest;
use App\Http\Requests\Admin\RoleRequest;
use App\Models\Access\Role;
use App\Models\Access\Permission;
use App\Models\User\User;

class UserRolesController extends Controller
{
    public function index()
    {
        $roles      = Role::all();
        $all_users  = User::all();
        $admins     = $users = [];

        foreach($all_users as $user) {
            if( $user->roles->count() > 0 ) {
                $admins[] = $user;
            }
            else {
                $users[] = $user;
            }
        }

        return view('admin.user-roles.index', compact('roles','admins','users'));
    }

    
    public function create()
    {
        $permissions = Permission::all();
        return view('admin.user-roles.create', compact('permissions'));
    }

    public function store(RoleRequest $request)
    {
        try {
            DB::transaction(function ()  use ($request) {
                $data = $request->validated();
    
                $role = Role::create([
                    'name' => $data['name'],
                    'description' => $data['description'],
                ]);

                $role->permissions()->sync($data['permissions'] ?? []);
                $role->syncNotificationCategories($data['notifications'] ?? []);
            });

            return redirect()->route('admin.user-roles.index')->with('success', 'Role created successfully');
        }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.user-roles.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function edit($id)
    {
        try  {
            $role           = Role::findOrFail($id);
            $permissions    = Permission::all();
            return view('admin.user-roles.edit', compact('role', 'permissions'));
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.user-roles.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function update(RoleRequest $request, $id)
    {
        try  {
            $role = Role::findOrFail($id);
            DB::transaction(function () use ($role,$request) {
                $data = $request->validated();

                $role->name         = $data['name'];
                $role->description  = $data['description'];

                $role->save();
                $role->permissions()->sync($data['permissions'] ?? []);
                $role->syncNotificationCategories($data['notifications'] ?? []);
            });

            return redirect()->back()->with('success', 'Role has been updated.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.user-roles.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function destroy($id)
    {
        try  {
            $role = Role::findOrFail($id);
            if( $role->users()->count() > 0 ) {
                throw new \Exception("Please remove all users from this role before deleting.");
            }
            $role->delete();
            return redirect()->route('admin.user-roles.index')->with('success', 'Role has been deleted.');
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('admin.user-roles.index')->withErrors(error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }
}
