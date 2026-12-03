@can('manage-user-status')
    @if(in_array($user->profile->status, ['pending', 'needs_revision'], true))
        <div class="card mb-4">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h5>{{ __('Profile verification') }}</h5>
                    <p class="mb-0">{{ __('Request corrections before verifying this account.') }}</p>
                    @if($user->profile->status === 'needs_revision')
                        <ul class="mt-2 mb-0">
                            @foreach($user->profile->revision_items ?? [] as $item)
                                <li>{{ __(config('profile-revision.items.'.$item, $item)) }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 mb-0">{{ $user->profile->reason }}</p>
                    @endif
                </div>
                <button class="btn btn-warning" type="button" data-bs-toggle="modal" data-bs-target="#revision-modal">{{ __('Send Back for Revision') }}</button>
            </div>
        </div>
        <div class="modal fade" id="revision-modal" tabindex="-1" aria-labelledby="revision-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                <form method="POST" action="{{ route('admin.users.revision', $user->id) }}">
                    @csrf
                    @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title" id="revision-title">{{ __('Send Back for Revision') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        @foreach(config('profile-revision.items') as $key => $label)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="items[]" id="revision-{{ $key }}" value="{{ $key }}" @checked(in_array($key, old('items', $user->profile->revision_items ?? [])))>
                                <label class="form-check-label" for="revision-{{ $key }}">{{ __($label) }}</label>
                            </div>
                        @endforeach
                        @error('items')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                        <label for="revision-reason" class="form-label mt-3">{{ __('Reason') }}</label>
                        <textarea class="form-control" id="revision-reason" name="reason" rows="3" maxlength="2000">{{ old('reason') }}</textarea>
                        @error('reason')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button class="btn btn-warning" type="submit">{{ __('Send Back') }}</button>
                    </div>
                </form>
            </div></div>
        </div>
    @endif
@endcan
