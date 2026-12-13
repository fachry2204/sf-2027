<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CsInbox;
use App\Services\IntegrationSettings;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Admin > Settings: WhatsApp gateway, SMTP and FTP (WD Cloud) credentials. */
class SettingsController extends Controller
{
    public function __construct(private IntegrationSettings $settings) {}

    public function index(): View
    {
        return view('admin.settings.index', [
            'wa' => $this->settings->forForm('wa'),
            'mail' => $this->settings->forForm('mail'),
            'ftp' => $this->settings->forForm('ftp'),
            'webhookUrl' => ($secret = CsInbox::webhookSecret()) ? route('webhooks.mpwa', $secret) : null,
        ]);
    }

    /** Creates (or replaces) the secret in the MPWA webhook URL; the old URL stops working at once. */
    public function webhook(Request $request): RedirectResponse
    {
        $request->validate(['webhook_password' => ['required', 'current_password']]);
        CsInbox::regenerateSecret();
        Log::info('MPWA webhook URL regenerated');

        return redirect()->to(route('admin.settings.index').'#wa')->with('status', __('New webhook URL created. Paste it into MPWA.'));
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        $data = $request->validate($this->rules($section) + [
            'current_password' => ['required', 'current_password'],
            'remove_secret' => ['nullable', 'boolean'],
        ]);

        $changed = $this->settings->save($section, $data, $request->boolean('remove_secret'));

        // Field names only, never values.
        Log::info('Integration settings updated', ['section' => $section, 'fields' => $changed]);

        return redirect()->to(route('admin.settings.index').'#'.$section)
            ->with('status', $changed ? __('Settings saved.') : __('Nothing changed.'));
    }

    /** Tests the values in the form (falling back to stored ones) without saving them. */
    public function test(Request $request, string $section): RedirectResponse
    {
        $data = $request->validate($this->rules($section));
        $this->settings->overlay($section, $this->settings->merged($section, $data));
        $user = current_user();
        $back = redirect()->to(route('admin.settings.index').'#'.$section);

        try {
            match ($section) {
                'wa' => $this->testWhatsApp($user),
                'mail' => $this->testMail($user),
                'ftp' => $this->testFtp(),
            };
        } catch (\Throwable $e) {
            Log::warning('Integration test failed', ['section' => $section, 'message' => $e->getMessage()]);

            return $back->withInput($request->except(['token', 'password']))->with('test_error', __('Test failed: :msg', ['msg' => $e->getMessage()]));
        }

        Log::info('Integration test passed', ['section' => $section]);

        return $back->withInput($request->except(['token', 'password']))->with('test_ok', match ($section) {
            'wa' => __('Test message sent to :to.', ['to' => $user->profile?->phone]),
            'mail' => __('Test email sent to :to.', ['to' => $user->email]),
            'ftp' => __('FTP connection works: a test file was written, read back and deleted.'),
        });
    }

    private function testWhatsApp($user): void
    {
        $phone = $user->profile?->phone;
        if (! config('services.whatsapp.url')) {
            throw new \RuntimeException(__('Gateway URL is empty.'));
        }
        if (! $phone) {
            throw ValidationException::withMessages(['wa' => __('Your account has no phone number to send the test to.')]);
        }
        WhatsAppService::singleSend($phone, 'SoundFresh: '.__('WhatsApp gateway test message.'));
    }

    private function testMail($user): void
    {
        config(['mail.default' => 'smtp']);
        app('mail.manager')->purge('smtp');
        Mail::mailer('smtp')->raw(__('SoundFresh SMTP test email.'), fn ($m) => $m->to($user->email)->subject('SoundFresh: '.__('SMTP test')));
    }

    private function testFtp(): void
    {
        Storage::forgetDisk('ftp');
        $disk = Storage::disk('ftp');
        $path = 'tracks/.soundfresh-test-'.now()->format('YmdHis');
        $body = 'soundfresh '.now()->toIso8601String();

        if (! $disk->put($path, $body)) {
            throw new \RuntimeException(__('Could not write to the FTP server. Check host, login and folder permissions.'));
        }
        $read = $disk->get($path);
        $disk->delete($path);
        if ($read !== $body) {
            throw new \RuntimeException(__('The file read back from FTP does not match.'));
        }
    }

    private function rules(string $section): array
    {
        $host = ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'];
        $port = ['nullable', 'integer', 'between:1,65535'];

        return match ($section) {
            'wa' => [
                'url' => ['nullable', 'url:https,http', 'max:190'],
                'number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+]+$/'],
                'token' => ['nullable', 'string', 'max:255'],
                'verify_ssl' => ['nullable', 'boolean'],
            ],
            'mail' => [
                'host' => $host, 'port' => $port,
                'username' => ['nullable', 'string', 'max:190'],
                'password' => ['nullable', 'string', 'max:255'],
                'from_address' => ['nullable', 'email', 'max:190'],
                'from_name' => ['nullable', 'string', 'max:100'],
            ],
            'ftp' => [
                'host' => $host, 'port' => $port,
                'root' => ['nullable', 'string', 'max:190', 'regex:/^\/[^\x00-\x1F]*$/', 'not_regex:/\.\./'],
                'username' => ['nullable', 'string', 'max:190'],
                'password' => ['nullable', 'string', 'max:255'],
                'ssl' => ['nullable', 'boolean'],
                'passive' => ['nullable', 'boolean'],
            ],
            default => abort(404),
        };
    }
}
