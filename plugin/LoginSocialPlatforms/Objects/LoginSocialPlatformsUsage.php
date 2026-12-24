<?php

/** Local UTC counters. Only successful sign-ins need a site-specific account fingerprint. */
class LoginSocialPlatformsUsage
{
    const TABLE = 'loginsocialplatforms_usage';
    const EVENTS = ['starts', 'signins', 'registrations', 'linked', 'canceled', 'errors', 'incomplete'];
    const COLUMNS = ['signins', 'accounts', 'registrations', 'linked', 'starts', 'canceled', 'errors', 'incomplete'];

    public static function accountKey($id)
    {
        global $global;
        $salt = !empty($global['saltV2']) ? $global['saltV2'] : ($global['salt'] ?? '');
        if (!is_string($salt) || $salt === '' || $salt === '11234567890abcdef' || (int) $id < 1) {
            return '';
        }
        return hash_hmac('sha256', "LoginSocialPlatforms:usage:v1\0" . $global['webSiteRootURL'] . "\0" . (int) $id, $salt);
    }

    /** A restored database can predate 1.3 even when the enabled plugin files are current. */
    public static function ensureTable()
    {
        global $tableExists;
        if (ObjectYPT::isTableInstalled(self::TABLE)) {
            return true;
        }
        static $attempted = false;
        if (!$attempted) {
            $attempted = true;
            sqlDAL::executeFile(dirname(__DIR__) . '/install/install.sql');
            // Both ObjectYPT and sqlDAL cache the earlier negative lookup for this request.
            $result = sqlDAL::readSql("SHOW TABLES LIKE 'loginsocialplatforms_usage'", '', [], true);
            if ($result) {
                $tableExists[self::TABLE] = sqlDAL::num_rows($result) > 0;
                sqlDAL::close($result);
            }
        }
        return !empty($tableExists[self::TABLE]);
    }

    public static function record($provider, $event, $account = '')
    {
        try {
            if (!is_string($provider) || !preg_match('/^[a-z0-9_-]{1,32}$/D', $provider)
                || !in_array($event, self::EVENTS, true) || !self::ensureTable()) {
                return;
            }
            $key = $event === 'signins' && preg_match('/^[0-9a-f]{64}$/D', $account) ? $account : '';
            sqlDAL::writeSql(
                'INSERT INTO loginsocialplatforms_usage (day, provider, event, account) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE hits = hits + 1',
                'ssss', [gmdate('Y-m-d'), $provider, $event, $key]
            );
        } catch (Throwable $e) {
            _error_log('LoginSocialPlatforms: could not record usage (' . get_class($e) . ')', AVideoLog::$WARNING);
        }
    }

    public static function purge()
    {
        if (ObjectYPT::isTableInstalled(self::TABLE)) {
            sqlDAL::writeSql('DELETE FROM loginsocialplatforms_usage WHERE day < ?', 's', [gmdate('Y-m-d', time() - 89 * 86400)]);
        }
    }

    public static function filters($query, $now)
    {
        $oldest = gmdate('Y-m-d', $now - 89 * 86400);
        $today = gmdate('Y-m-d', $now);
        $from = $query['from'] ?? gmdate('Y-m-d', $now - 29 * 86400);
        $to = $query['to'] ?? $today;
        $provider = $query['provider'] ?? '';
        foreach ([$from, $to] as $date) {
            if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
                || $date < $oldest || $date > $today || gmdate('Y-m-d', (int) strtotime("$date UTC")) !== $date) {
                return null;
            }
        }
        if ($from > $to || !is_string($provider) || ($provider !== '' && !preg_match('/^[a-z0-9_-]{1,32}$/D', $provider))) {
            return null;
        }
        return compact('from', 'to', 'provider', 'oldest', 'today');
    }

    public static function report($filters)
    {
        $where = 'day BETWEEN ? AND ?';
        $params = [$filters['from'], $filters['to']];
        if ($filters['provider'] !== '') {
            $where .= ' AND provider = ?';
            $params[] = $filters['provider'];
        }
        $columns = ["COUNT(DISTINCT NULLIF(account,'')) AS accounts"];
        foreach (self::EVENTS as $event) {
            $columns[] = "COALESCE(SUM(CASE WHEN event = '$event' THEN hits ELSE 0 END),0) AS $event";
        }
        $select = implode(', ', $columns);
        $groups = [];
        foreach (['total', 'provider', 'day'] as $group) {
            $field = $group === 'total' ? "'total'" : $group;
            $suffix = $group === 'total' ? '' : " GROUP BY $group ORDER BY signins DESC, starts DESC, label";
            $result = sqlDAL::readSql("SELECT $field AS label, $select FROM loginsocialplatforms_usage WHERE $where $suffix",
                str_repeat('s', count($params)), $params, true);
            if (!$result) {
                throw new RuntimeException('Report unavailable');
            }
            $groups[$group] = [];
            while ($row = sqlDAL::fetchAssoc($result)) {
                $name = $row['label'];
                unset($row['label']);
                $groups[$group][$name] = array_map('intval', $row);
            }
            sqlDAL::close($result);
        }
        for ($t = strtotime($filters['from'] . ' UTC'); $t <= strtotime($filters['to'] . ' UTC'); $t += 86400) {
            $groups['day'][gmdate('Y-m-d', $t)] ??= array_fill_keys(self::COLUMNS, 0);
        }
        ksort($groups['day']);
        return $groups;
    }

    public static function csv($out, $filters, $groups)
    {
        fputcsv($out, ['from_utc', 'to_utc', 'provider_filter', 'group', 'value', ...self::COLUMNS], ',', '"', '');
        foreach ($groups as $dimension => $rows) {
            foreach ($rows as $label => $row) {
                $values = [$filters['from'], $filters['to'], $filters['provider'], $dimension, $label];
                foreach (self::COLUMNS as $column) {
                    $values[] = $row[$column];
                }
                fputcsv($out, array_map(static function ($value) {
                    return str_starts_with((string) $value, '-') ? "'" . $value : $value;
                }, $values), ',', '"', '');
            }
        }
    }
}
