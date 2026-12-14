import io, json, os, shutil

B = 'docs/backups/before-features'

def edit(p, old, new, n=1):
    bak = os.path.join(B, p.replace('/', '__'))
    if not os.path.exists(bak):
        shutil.copy(p, bak)
    s = io.open(p, encoding='utf-8', newline='').read()
    nl = '\r\n' if '\r\n' in s else '\n'
    s = s.replace('\r\n', '\n')
    assert s.count(old) == n, (p, old[:70], s.count(old))
    io.open(p, 'w', encoding='utf-8', newline='').write(s.replace(old, new).replace('\n', nl))

# server: accept the field from staff who may set it, and never erase it when it is not sent
edit('app/V2/Domains/Aggregator/Services/ReleaseService.php',
     "            $release->aggregator        = $data['aggregator'] ?? null;\n",
     "            if (array_key_exists('aggregator', $data)) {\n                $release->aggregator    = $data['aggregator'];\n            }\n")
R = 'app/V2/Domains/Aggregator/Requests/AdminReleaseRequest.php'
edit(R, "        return parent::rules() + [\n", """        // Only staff who may review releases pick the aggregator; from others it is ignored.
        $aggregator = current_user()?->hasPermission('manage-releases-status')
            ? ['aggregator' => ['sometimes', 'nullable', Rule::in(array_merge(
                array_values(\\App\\Support\\Aggregators::all()),
                // a release may still carry a name that is no longer in the list
                array_filter([\\Illuminate\\Support\\Facades\\DB::table('releases')->where('id', $this->route('id'))->value('aggregator')]),
            ))]]
            : [];

        return parent::rules() + $aggregator + [
""")

# form
edit('resources/react/release/utils.ts',
     "  if (release.aggregator) form.append('aggregator', release.aggregator);\n",
     "  // Sent even when empty, so staff can clear it. Ignored for customers.\n  form.append('aggregator', release.aggregator ?? '');\n")
C = 'resources/react/shared/context/BootstrapContext.tsx'
edit(C, "  profiles: ProfileOption[];\n", "  profiles: ProfileOption[];\n  /** Aggregator names from Settings; empty unless the user may assign one. */\n  aggregators?: string[];\n")
H = 'resources/react/shared/hooks/useFormBootstrap.ts'
edit(H, "          profiles: formResult.options?.profiles ?? [],\n",
     "          profiles: formResult.options?.profiles ?? [],\n          aggregators: (formResult.options as { aggregators?: string[] } | undefined)?.aggregators ?? [],\n")
A = 'resources/react/shared/components/AdminAssignmentFields.tsx'
edit(A, "  ownerLocked?: boolean;\n}\n", "  ownerLocked?: boolean;\n  /** Releases only: where the release is distributed. */\n  aggregator?: string;\n  onAggregatorChange?: (aggregator: string) => void;\n}\n")
edit(A, "  ownerLocked = false,\n}: Props) => {\n  const { capabilities, profiles: seed } = useBootstrap();\n",
     "  ownerLocked = false,\n  aggregator = '',\n  onAggregatorChange,\n}: Props) => {\n  const { capabilities, profiles: seed, aggregators = [] } = useBootstrap();\n")
edit(A, """            </div>
          )}
        </div>

      </div>
""", """            </div>
          )}

          {onAggregatorChange && aggregators.length > 0 && (
            <div className='col-md-6'>
              <FormGroup label={t('Aggregator')} error={fieldError('aggregator')}>
                <Select value={aggregator} onChange={(e) => onAggregatorChange(e.target.value)}>
                  <option value="">{t('-- Unassigned --')}</option>
                  {aggregator && !aggregators.includes(aggregator) && <option value={aggregator}>{aggregator}</option>}
                  {aggregators.map((name) => (
                    <option key={name} value={name}>{name}</option>
                  ))}
                </Select>
              </FormGroup>
            </div>
          )}
        </div>

      </div>
""")
edit('resources/react/release/components/ReleaseWizard.tsx',
     "                    onStatusChange={(status) => updateFormData({ status })}\n",
     "                    onStatusChange={(status) => updateFormData({ status })}\n                    aggregator={formData.aggregator}\n                    onAggregatorChange={(aggregator) => updateFormData({ aggregator })}\n")

t = 'tests/Feature/FollowUpSettlementTest.php'
s = io.open(t, encoding='utf-8', newline='').read()
s = s.replace("    /** A releases row with every column", r'''    public function test_staff_choose_the_aggregator_when_saving_a_release(): void
    {
        $rules = function (User $user) {
            $this->actingAs($user);

            return (new \App\V2\Domains\Aggregator\Requests\AdminReleaseRequest())->rules();
        };

        $this->assertArrayHasKey('aggregator', $rules($this->staff(['manage-releases-status'])));
        // without the permission the field is dropped, and the stored value stays
        $this->assertArrayNotHasKey('aggregator', $rules($this->staff(['view-releases'])));
    }

    /** A releases row with every column''')
io.open(t, 'w', encoding='utf-8', newline='').write(s)
print('ok')
