<?php

namespace App\Http\Controllers;

use App\Models\MailRule;
use App\Models\WebmailSetting;
use App\Services\SieveClient;
use App\Services\WebmailService;
use App\Support\HtmlSignature;
use App\Support\SieveScript;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/** Settings of the mailbox that is open in the webmail: the signature and the filters. */
class WebmailSettingsController extends Controller
{
    public function __construct(
        private readonly WebmailService $webmail,
        private readonly SieveClient $sieve,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $credentials = $this->credentials($request);

        if (! $credentials) {
            return response()->json(['error' => 'not_connected'], 401);
        }

        $email = $credentials['email'];

        return response()->json([
            'signature' => WebmailSetting::where('mailbox_email', $email)->value('signature'),
            'swipe' => WebmailSetting::swipeFor($email),
            'rules' => MailRule::where('mailbox_email', $email)->orderBy('position')->orderBy('id')
                ->get(['id', 'name', 'enabled', 'match', 'conditions', 'actions']),
            'filtersAvailable' => $this->sieve->available(),
        ]);
    }

    public function updateSignature(Request $request): JsonResponse
    {
        $credentials = $this->credentials($request);

        if (! $credentials) {
            return response()->json(['error' => 'not_connected'], 401);
        }

        $data = $request->validate(['signature' => ['nullable', 'string', 'max:'.HtmlSignature::MAX_LENGTH]]);
        $signature = HtmlSignature::clean($data['signature'] ?? null);

        WebmailSetting::updateOrCreate(['mailbox_email' => $credentials['email']], ['signature' => $signature]);

        // The cleaned HTML, which is what compose will insert.
        return response()->json(['signature' => $signature]);
    }

    public function updateSwipe(Request $request): JsonResponse
    {
        $credentials = $this->credentials($request);

        if (! $credentials) {
            return response()->json(['error' => 'not_connected'], 401);
        }

        $data = $request->validate([
            'right' => ['required', Rule::in(WebmailSetting::SWIPE_ACTIONS)],
            'left' => ['required', Rule::in(WebmailSetting::SWIPE_ACTIONS)],
        ]);

        WebmailSetting::updateOrCreate(
            ['mailbox_email' => $credentials['email']],
            ['swipe_right' => $data['right'], 'swipe_left' => $data['left']],
        );

        return response()->json(['swipe' => $data]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $credentials = $this->credentials($request);

        if (! $credentials) {
            return response()->json(['error' => 'not_connected'], 401);
        }

        $data = $this->validatedRule($request, $credentials);

        if (! is_array($data)) {
            return $data;
        }

        return $this->saveAndSync($credentials, function () use ($credentials, $data) {
            $position = (int) MailRule::where('mailbox_email', $credentials['email'])->max('position') + 1;

            return MailRule::create($data + ['mailbox_email' => $credentials['email'], 'position' => $position]);
        });
    }

    public function updateRule(Request $request, int $rule): JsonResponse
    {
        $credentials = $this->credentials($request);

        if (! $credentials) {
            return response()->json(['error' => 'not_connected'], 401);
        }

        $model = MailRule::where('mailbox_email', $credentials['email'])->findOrFail($rule);
        $data = $this->validatedRule($request, $credentials);

        if (! is_array($data)) {
            return $data;
        }

        return $this->saveAndSync($credentials, function () use ($model, $data) {
            $model->update($data);

            return $model;
        });
    }

    public function destroyRule(Request $request, int $rule): JsonResponse
    {
        $credentials = $this->credentials($request);

        if (! $credentials) {
            return response()->json(['error' => 'not_connected'], 401);
        }

        $model = MailRule::where('mailbox_email', $credentials['email'])->findOrFail($rule);

        return $this->saveAndSync($credentials, function () use ($model) {
            $model->delete();

            return null;
        });
    }

    /**
     * Saves the change and sends the new script to the mail server in one step: when the server does not
     * take it, the change is undone, so the list never shows a filter that is not running.
     */
    private function saveAndSync(array $credentials, callable $change): JsonResponse
    {
        if (! $this->sieve->available()) {
            return response()->json(['error' => 'Filters need DOVECOT_MASTER_PASSWORD to be set.'], 422);
        }

        try {
            $rule = DB::transaction(function () use ($credentials, $change) {
                $rule = $change();

                $script = SieveScript::build(MailRule::where('mailbox_email', $credentials['email'])->get());
                $this->sieve->replace($credentials['email'], $script);

                return $rule;
            });
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'The mail server did not accept the filters: '.$e->getMessage()], 502);
        }

        return response()->json(['rule' => $rule?->only(['id', 'name', 'enabled', 'match', 'conditions', 'actions'])]);
    }

    /** The cleaned fields, or a 422 response with the first problem as `error` (what the dialog shows). */
    private function validatedRule(Request $request, array $credentials): array|JsonResponse
    {
        $validator = validator($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'enabled' => ['boolean'],
            'match' => ['required', Rule::in(['all', 'any'])],
            'conditions' => ['required', 'array', 'min:1', 'max:5'],
            'conditions.*.field' => ['required', Rule::in(MailRule::FIELDS)],
            'conditions.*.op' => ['required', Rule::in(MailRule::OPERATORS)],
            'conditions.*.value' => ['required', 'string', 'max:200'],
            'actions' => ['required', 'array', 'min:1', 'max:5'],
            'actions.*.type' => ['required', Rule::in(MailRule::ACTIONS)],
            'actions.*.folder' => ['required_if:actions.*.type,move', 'nullable', 'string', 'max:255'],
        ], [
            'conditions.required' => 'Add at least one condition.',
            'actions.required' => 'Choose what to do with the message.',
            'conditions.*.value.required' => 'A condition needs a value.',
            'actions.*.folder.required_if' => 'Choose the folder to move the message to.',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $data = $validator->validated();
        $data['enabled'] = $data['enabled'] ?? true;
        $data['conditions'] = array_map(fn ($c) => [
            'field' => $c['field'], 'op' => $c['op'], 'value' => trim($c['value']),
        ], $data['conditions']);
        $data['actions'] = array_map(fn ($a) => $a['type'] === 'move'
            ? ['type' => 'move', 'folder' => $a['folder']]
            : ['type' => $a['type']], $data['actions']);

        foreach ($data['conditions'] as $c) {
            if ($c['value'] === '') {
                return response()->json(['error' => 'A condition needs a value.'], 422);
            }
        }

        // Only a folder that exists can be a target: a typo would silently create a new one.
        $targets = array_column(array_filter($data['actions'], fn ($a) => $a['type'] === 'move'), 'folder');

        if ($targets) {
            try {
                $existing = array_column(array_filter(
                    $this->webmail->listFolders($credentials['email'], $credentials['password'], $credentials['auth_user'] ?? null),
                    fn ($f) => empty($f['virtual']),
                ), 'name');
            } catch (Throwable) {
                return response()->json(['error' => 'Could not read the folders of this mailbox.'], 502);
            }

            foreach ($targets as $folder) {
                if (! in_array($folder, $existing, true)) {
                    return response()->json(['error' => "Folder \"{$folder}\" does not exist."], 422);
                }
            }
        }

        return $data;
    }

    private function credentials(Request $request): ?array
    {
        $encrypted = $request->session()->get('webmail_credentials');

        if (blank($encrypted)) {
            return null;
        }

        try {
            return decrypt($encrypted);
        } catch (Throwable) {
            return null;
        }
    }
}
