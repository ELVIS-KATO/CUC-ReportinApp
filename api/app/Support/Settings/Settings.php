<?php

namespace App\Support\Settings;

use App\Models\Conference;
use App\Models\Setting;
use App\Support\CurrentConference;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reads conference settings through the registry (L2). Registered as a scoped singleton: each
 * conference's rows are read once per request (or per command) and every write forgets them.
 *
 * Next-period keys (registry `next`) are stored as {"history": [{"value", "from"}]}: the value in
 * force on a date is the last entry whose `from` is null or on or before it.
 */
final class Settings
{
    /** @var array<int, array<string, mixed>> conference id => key => stored value */
    private array $rows = [];

    /** @var array<int, Conference|null> */
    private array $conferences = [];

    private int|false|null $home = null;

    /** @var array<string, int>|null the IANA zone names, read once per process */
    private static ?array $zones = null;

    /** @var array<int, array<string, mixed>> conference id => key => a value worked out from settings */
    private array $memo = [];

    public static function instance(): self
    {
        return app(self::class);
    }

    /** The value in force today (or the code default). */
    public function get(string $key, ?int $conferenceId = null): mixed
    {
        $entry = Registry::get($key) ?? throw new \InvalidArgumentException("Unknown setting {$key}");
        $id = $this->conferenceId($conferenceId);
        if ($entry['column'] !== null) {
            return $this->columnValue($key, $entry, $id);
        }
        if ($entry['next'] !== null) {
            return $this->valueOn($key, $this->today($id), $id);
        }
        $rows = $id === null ? [] : $this->rowsOf($id);

        return array_key_exists($key, $rows) ? $rows[$key] : self::defaultOf($key);
    }

    /** A next-period key's value on a date (Y-m-d). */
    public function valueOn(string $key, string $date, ?int $conferenceId = null): mixed
    {
        $value = self::defaultOf($key);
        foreach ($this->history($key, $conferenceId) as $entry) {
            if ($entry['from'] === null || $entry['from'] <= $date) {
                $value = $entry['value'];
            }
        }

        return $value;
    }

    /**
     * A next-period key's history, oldest first.
     *
     * @return list<array{value: mixed, from: ?string}>
     */
    public function history(string $key, ?int $conferenceId = null): array
    {
        $id = $this->conferenceId($conferenceId);
        $stored = $id === null ? null : ($this->rowsOf($id)[$key] ?? null);
        $history = is_array($stored) && isset($stored['history']) && is_array($stored['history']) ? $stored['history'] : [];

        return array_values(array_map(fn ($e) => ['value' => $e['value'] ?? null, 'from' => $e['from'] ?? null], $history));
    }

    /** A saved change of a next-period key that is not yet in force: {value, applies_from} or null. */
    public function pending(string $key, ?int $conferenceId = null): ?array
    {
        $id = $this->conferenceId($conferenceId);
        $today = $this->today($id);
        $later = array_values(array_filter($this->history($key, $id), fn ($e) => $e['from'] !== null && $e['from'] > $today));

        return $later === [] ? null : ['value' => end($later)['value'], 'applies_from' => end($later)['from']];
    }

    public static function defaultOf(string $key): mixed
    {
        $entry = Registry::get($key);
        if ($key === 'calendar.timezone') {
            return config('app.timezone') ?: 'UTC';
        }

        return $entry['default'] ?? null;
    }

    public function timezone(?int $conferenceId = null): string
    {
        $tz = $this->get('calendar.timezone', $conferenceId);

        self::$zones ??= array_flip(timezone_identifiers_list());

        return is_string($tz) && isset(self::$zones[$tz]) ? $tz : (config('app.timezone') ?: 'UTC');
    }

    /** Fills {short_name} and {name} from the organisation settings (L3). */
    public function fill(?string $text, ?int $conferenceId = null): string
    {
        return strtr((string) $text, [
            '{short_name}' => (string) $this->get('org.short_name', $conferenceId),
            '{name}' => (string) $this->get('org.name', $conferenceId),
        ]);
    }

    public const REFERENCE_PREFIX_MAX = 32;

    /**
     * The prefix of new reference numbers: tokens filled, upper-cased, A–Z 0–9 and - only, at most
     * 32 characters (a long {name} is cut, review S6); empty = the slug.
     */
    public function referencePrefix(?int $conferenceId = null): string
    {
        $id = $this->conferenceId($conferenceId);
        $prefix = self::cleanPrefix($this->fill((string) $this->get('org.reference_prefix', $id), $id));
        if ($prefix === '') {
            $prefix = self::cleanPrefix((string) ($this->conference($id)?->slug ?? ''));
        }

        return $prefix !== '' ? $prefix : 'REF';
    }

    /** A filled prefix as reference numbers carry it: upper-cased, A–Z 0–9 and - only, cut to 32. */
    public static function cleanPrefix(string $filled): string
    {
        return substr((string) preg_replace('/[^A-Z0-9-]/', '', strtoupper($filled)), 0, self::REFERENCE_PREFIX_MAX);
    }

    public function conference(?int $conferenceId = null): ?Conference
    {
        $id = $this->conferenceId($conferenceId);
        if ($id === null) {
            return null;
        }

        return $this->conferences[$id] ??= Conference::query()->withTrashed()->find($id);
    }

    /**
     * The conference a read is for: the one given, else the one in context, else the first active
     * non-demo conference (console work and public routes of a one-conference deployment, D6).
     */
    public function conferenceId(?int $conferenceId = null): ?int
    {
        return $conferenceId ?? app(CurrentConference::class)->id() ?? $this->homeConferenceId();
    }

    public function homeConferenceId(): ?int
    {
        if ($this->home === null) {
            try {
                $id = Conference::query()->where('status', 'active')->where('is_demo', false)->orderBy('id')->value('id');
            } catch (Throwable) {
                $id = null; // no tables yet (fresh install, migrations running)
            }
            $this->home = $id === null ? false : (int) $id;
        }

        return $this->home === false ? null : $this->home;
    }

    /** Writes one stored value (a settings row or a conference column). Callers validate and audit. */
    public function write(int $conferenceId, string $key, mixed $stored): void
    {
        $entry = Registry::get($key);
        if ($entry['column'] !== null) {
            Conference::query()->whereKey($conferenceId)->update([$entry['column'] => $stored]);
        } else {
            $row = Setting::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('key', $key)->first();
            if ($row) {
                $row->update(['value' => $stored]);
            } else {
                Setting::withoutGlobalScope('conference')->create(['conference_id' => $conferenceId, 'key' => $key, 'value' => $stored]);
            }
        }
        $this->forget($conferenceId);
    }

    /** A value worked out once per request (or command) for a conference; forgotten with its settings. */
    public function remember(int $conferenceId, string $key, callable $make): mixed
    {
        if (! array_key_exists($key, $this->memo[$conferenceId] ?? [])) {
            $this->memo[$conferenceId][$key] = $make();
        }

        return $this->memo[$conferenceId][$key];
    }

    public function forget(?int $conferenceId = null): void
    {
        if ($conferenceId === null) {
            $this->rows = [];
            $this->conferences = [];
            $this->memo = [];
            $this->home = null;

            return;
        }
        unset($this->rows[$conferenceId], $this->conferences[$conferenceId], $this->memo[$conferenceId]);
    }

    /** @return array<string, mixed> */
    private function rowsOf(int $id): array
    {
        if (! array_key_exists($id, $this->rows)) {
            try {
                $this->rows[$id] = Setting::withoutGlobalScope('conference')->where('conference_id', $id)
                    ->get(['key', 'value'])->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])->all();
            } catch (Throwable) {
                return [];
            }
        }

        return $this->rows[$id];
    }

    private function columnValue(string $key, array $entry, ?int $id): mixed
    {
        $conference = $this->conference($id);
        if (! $conference) {
            return self::defaultOf($key);
        }

        return $conference->getAttribute($entry['column']);
    }

    /** Today in the conference timezone (the timezone key is never next-period, so no recursion). */
    private function today(?int $id): string
    {
        return Carbon::now($this->timezone($id))->toDateString();
    }
}
