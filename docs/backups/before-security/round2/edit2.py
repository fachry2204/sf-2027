exec(open('docs/backups/before-security/round2/edit.py',encoding='utf-8').read().split("keep('app/helpers.php')")[0])
edit('app/V2/Domains/Common/Traits/HandlesJsonResponses.php',"[$th->getMessage()]","[error_message($th)]")
p='resources/views/components/profile-view.blade.php'
edit(p,"""                                <div class="action-buttons">
                                    @if ($doc == 'signature')""","""                                <div class="action-buttons">
                                    @if ($type == 'customer' && $user->profile->status == 'verified' && $user->profile->identities->contains('type', $doc))
                                        <span class="badge bg-secondary-subtle text-secondary"><i class="material-icons-outlined me-1" style="font-size: 14px; vertical-align: middle;">lock</i>{{ __('Locked') }}</span>
                                    @elseif ($doc == 'signature')""")
