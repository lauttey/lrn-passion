<?php
/**
 * The café schedule, shared by the staff Schedule page and the admin Schedule & grades page.
 * Days are columns, staff are rows, and each cell shows that day's shift and stations (a scholar can have
 * several stations in one day). Admins also assign days, mark leave and grade finished shifts 0–100.
 * Grades are private: on the staff view each person sees only their own grades and week average.
 */

/** "6 AM", "12:30 PM" */
function fmt_clock(string $t): string
{
    $ts = strtotime($t);
    return date(date('i', $ts) === '00' ? 'g A' : 'g:i A', $ts);
}

function shift_span(?array $shift): string
{
    return $shift ? fmt_clock($shift['start_time']) . '–' . fmt_clock($shift['end_time']) : '';
}

function week_label(string $monday): string
{
    $sun = date('Y-m-d', strtotime("$monday +6 days"));
    $sameMonth = date('m', strtotime($monday)) === date('m', strtotime($sun));
    return fmt_date($monday, 'M j') . ' – ' . fmt_date($sun, $sameMonth ? 'j, Y' : 'M j, Y');
}

/** Week arrows and the Café schedule / My schedule switch. */
function schedule_toolbar(string $monday, string $view, string $base, bool $showMine): string
{
    $q = fn (array $p) => e($base . '?' . http_build_query($p));
    $prev = date('Y-m-d', strtotime("$monday -7 days"));
    $next = date('Y-m-d', strtotime("$monday +7 days"));
    $thisWeek = week_start(today());
    $keep = $view === 'me' ? ['view' => 'me'] : [];
    $h = '<div class="sched-tools">';
    if ($showMine) {
        $h .= '<nav class="segmented" aria-label="Schedule view">'
            . '<a class="seg-link' . ($view === 'cafe' ? ' is-on' : '') . '" href="' . $q(['week' => $monday]) . '"' . ($view === 'cafe' ? ' aria-current="page"' : '') . '>' . icon('users') . 'Café schedule</a>'
            . '<a class="seg-link' . ($view === 'me' ? ' is-on' : '') . '" href="' . $q(['week' => $monday, 'view' => 'me']) . '"' . ($view === 'me' ? ' aria-current="page"' : '') . '>' . icon('user') . 'View my schedule</a>'
            . '</nav>';
    }
    $h .= '<span class="grow"></span><div class="week-nav">'
        . '<a class="icon-btn" href="' . $q(['week' => $prev] + $keep) . '" aria-label="Previous week">' . icon('chevron-left') . '</a>'
        . '<span class="week">' . e(week_label($monday)) . '</span>'
        . '<a class="icon-btn" href="' . $q(['week' => $next] + $keep) . '" aria-label="Next week">' . icon('chevron-right') . '</a>'
        . ($monday !== $thisWeek ? '<a class="btn btn-sm" href="' . $q(['week' => $thisWeek] + $keep) . '">This week</a>' : '')
        . '</div></div>';
    return $h;
}

/** Station chips for the legend. */
function station_legend(): string
{
    $h = '<div class="sched-legend" aria-label="Stations">';
    foreach (sort_by(live_rows('stations'), 'sort_order') as $s) {
        $h .= '<span title="' . e($s['description']) . '">' . station_chip($s) . '</span>';
    }
    return $h . '<span class="duty-leave legend-leave">On leave</span></div>';
}

/** One cell of the grid. $showGrade: false hides the grade (staff only see their own grades, not other people's). */
function duty_cell(?array $a, array $user, string $date, bool $admin, bool $showGrade = true): string
{
    if (!$a) {
        if ($admin) {
            return '<button type="button" class="duty-off" data-add-duty="' . (int) $user['user_id'] . '" data-date="' . e($date) . '" aria-label="Assign ' . e($user['first_name']) . ' on ' . e(fmt_date($date, 'D M j')) . '">' . icon('plus') . '</button>';
        }
        return '<div class="duty-off">Off</div>';
    }
    $payload = e(json_encode(['id' => (int) $a['assignment_id'], 'staff' => (int) $a['staff_id'], 'date' => $a['duty_date'], 'type' => $a['duty_type'],
        'shift' => $a['shift_id'] ? (int) $a['shift_id'] : null, 'stations' => array_map(fn ($s) => (int) $s['station_id'], $a['stations']),
        'notes' => $a['notes'], 'graded' => (bool) $a['grade']]));
    if ($a['duty_type'] === 'LEAVE') {
        $inner = '<span>On leave</span>' . ($a['notes'] ? '<small>' . e($a['notes']) . '</small>' : '');
        return $admin ? '<button type="button" class="duty duty-leave" data-edit-duty="' . $payload . '" title="Change this day">' . $inner . '</button>' : '<div class="duty duty-leave">' . $inner . '</div>';
    }
    $chips = '';
    foreach ($a['stations'] as $s) {
        $chips .= station_chip($s, true);
    }
    $auto = $admin && (int) ($a['is_automatic'] ?? 0) ? '<span class="auto-tag" title="Filled in by Automatic: same shift as their last work day, next station in the rotation. Click to set it by hand.">Auto</span>' : '';
    $body = '<span class="duty-shift">' . e($a['shift']['shift_name'] ?? '') . ' · ' . e(shift_span($a['shift'])) . $auto . '</span><span class="duty-stations">' . $chips . '</span>';
    $h = '<div class="duty' . ($a['ended'] ? ' is-ended' : '') . '">';
    $h .= $admin ? '<button type="button" class="duty-edit" data-edit-duty="' . $payload . '" title="Change this day">' . $body . '</button>' : $body;
    if ($a['grade'] && !$showGrade) {
        // someone else's grade on the staff view: private, so nothing is shown
    } elseif ($a['grade']) {
        $g = (int) $a['grade']['grade'];
        $label = $g . '<small>/100</small>';
        $title = 'Graded by ' . ($a['grader'] ?: 'an admin') . ($a['grade']['remarks'] ? ': ' . $a['grade']['remarks'] : '');
        $h .= $admin
            ? '<button type="button" class="grade-pill tone-' . grade_tone($g) . '" data-grade="' . (int) $a['assignment_id'] . '" data-value="' . $g . '" data-remarks="' . e($a['grade']['remarks'] ?? '') . '"'
                . ' data-who="' . e($user['first_name']) . '" data-day="' . e(fmt_date($date, 'D M j')) . '" title="' . e($title) . ' · click to change" aria-label="' . e($user['first_name'] . '\'s grade ' . $g . ' out of 100 on ' . fmt_date($date, 'D M j') . '. Change it') . '">'
                . $label . '<span class="grade-edit-ico">' . icon('edit') . '</span></button>'
            : '<span class="grade-pill tone-' . grade_tone($g) . '" title="' . e($title) . '">' . $label . '</span>';
    } elseif ($a['ended'] && $admin) {
        $h .= '<button type="button" class="rate-pill" data-grade="' . (int) $a['assignment_id'] . '" data-who="' . e($user['first_name']) . '" data-day="' . e(fmt_date($date, 'D M j')) . '">' . icon('star') . 'Rate</button>';
    } elseif (!$a['ended'] && $a['duty_type'] === 'WORK' && $a['shift']) {
        // still to come or under way: the page turns it into "On shift now", then the Rate button, as the clock passes
        $start = strtotime($date . ' ' . $a['shift']['start_time']);
        $end = strtotime($date . ' ' . $a['shift']['end_time']);
        $live = ' data-live-shift data-starts-in="' . ($start - time()) . '" data-ends-in="' . ($end - time()) . '"'
            . ($admin ? ' data-rate-id="' . (int) $a['assignment_id'] . '" data-who="' . e($user['first_name']) . '" data-day="' . e(fmt_date($date, 'D M j')) . '"' : '');
        if ($date === today()) {
            $h .= '<span class="duty-now"' . $live . '>' . ($start <= time() ? 'On shift now' : 'Starts ' . e(fmt_clock($a['shift']['start_time']))) . '</span>';
        } else {
            $h .= '<span class="duty-now" hidden' . $live . '></span>';
        }
    }
    return $h . '</div>';
}

/** The week grid. */
function schedule_grid(array $sched, bool $admin, int $meId): string
{
    $today = today();
    $h = '<div class="sched-wrap"><table class="sched"><thead><tr><th class="who" scope="col">Staff <span class="faint">· ' . count($sched['rows']) . '</span></th>';
    foreach ($sched['days'] as $d) {
        $on = 0;
        foreach ($sched['rows'] as $r) {
            $c = $r['cells'][$d] ?? null;
            $on += $c && $c['duty_type'] === 'WORK' ? 1 : 0;
        }
        $auto = !empty($sched['auto'][$d]);
        $switch = '';
        if ($admin) {
            // Automatic: everyone continues from their last work day (same shift, next station); past days can't change
            $past = $d < $today;
            $switch = '<label class="auto-day' . ($auto ? ' is-on' : '') . '" title="' . e($past ? 'Past days stay as they were.' : 'Fill this day from each person\'s last work day: same shift, next station in the rotation. Duties you set by hand stay.') . '">'
                . '<input type="checkbox" data-auto-day="' . e($d) . '" data-day-name="' . e(fmt_date($d, 'D M j')) . '"' . ($auto ? ' checked' : '') . ($past ? ' disabled' : '') . '><span>Automatic</span></label>';
        }
        $h .= '<th scope="col" class="' . ($d === $today ? 'is-today' : '') . ($auto ? ' is-auto' : '') . '"><span>' . e(fmt_date($d, 'D')) . '</span><span class="d">' . e(fmt_date($d, 'j')) . '</span><small>' . $on . ' on duty</small>' . $switch . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    if (!$sched['rows']) {
        $h .= '<tr><td colspan="8" class="muted" style="padding:28px;text-align:center">No one holds the Staff role yet.</td></tr>';
    }
    foreach ($sched['rows'] as $r) {
        $u = $r['user'];
        // grades are private: admins see everyone's, staff only their own
        $showGrades = $admin || (int) $u['user_id'] === $meId;
        $sub = $u['scholar'] ? ($u['scholar']['batch']['batch_name'] ?? 'Scholar') : 'Staff';
        $whoInner = '<span class="avatar avatar-sm">' . e(initials($u['name'])) . '</span><div>'
            . '<strong>' . e($u['name']) . ((int) $u['user_id'] === $meId ? ' <span class="faint">(you)</span>' : '') . '</strong>'
            . '<small>' . e($sub) . ($showGrades && $r['week_avg'] !== null ? ' · week avg <b class="tone-text-' . grade_tone((int) $r['week_avg']) . '">' . (int) $r['week_avg'] . '</b>' : '') . '</small></div>';
        // admins: the name opens that person's grade summary (scripts/pages/schedule-admin.js)
        $who = $admin
            ? '<button type="button" class="who-in who-btn" data-staff-summary="' . (int) $u['user_id'] . '" title="See ' . e($u['first_name']) . '\'s grade summary">' . $whoInner . '<span class="who-go">' . icon('chevron-right') . '</span></button>'
            : '<div class="who-in">' . $whoInner . '</div>';
        $h .= '<tr class="' . ((int) $u['user_id'] === $meId ? 'is-me' : '') . '"><th scope="row" class="who">' . $who . '</th>';
        foreach ($sched['days'] as $d) {
            $h .= '<td class="' . ($d === $today ? 'is-today' : '') . '"><div class="scell">' . duty_cell($r['cells'][$d] ?? null, $u, $d, $admin, $showGrades) . '</div></td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}

/** One person's week as day cards, with their grades and training progress. */
function my_schedule(array $sched, int $meId): string
{
    $row = null;
    foreach ($sched['rows'] as $r) {
        if ((int) $r['user']['user_id'] === $meId) {
            $row = $r;
        }
    }
    if (!$row) {
        return empty_state('You\'re not on the schedule', 'Only accounts with the Staff role have shifts. Ask an admin if this looks wrong.', '', 'calendar');
    }
    $today = today();
    $h = '<div class="my-week">';
    $shifts = 0;
    $hours = 0;
    foreach ($sched['days'] as $d) {
        $a = $row['cells'][$d] ?? null;
        $h .= '<article class="my-day' . ($d === $today ? ' is-today' : '') . ($a && $a['duty_type'] === 'LEAVE' ? ' is-leave' : '') . (!$a ? ' is-off' : '') . '">';
        $h .= '<h3>' . e(fmt_date($d, 'l')) . '<strong>' . e(fmt_date($d, 'M j')) . '</strong></h3>';
        if (!$a) {
            $h .= '<p class="faint">Day off</p>';
        } elseif ($a['duty_type'] === 'LEAVE') {
            $h .= '<p class="my-leave">On leave</p>' . ($a['notes'] ? '<p class="small muted">' . e($a['notes']) . '</p>' : '');
        } else {
            $shifts++;
            $hours += (strtotime($a['shift']['end_time']) - strtotime($a['shift']['start_time'])) / 3600;
            $h .= '<p class="my-shift"><strong>' . e($a['shift']['shift_name']) . '</strong><span>' . e(shift_span($a['shift'])) . '</span></p><div class="duty-stations">';
            foreach ($a['stations'] as $s) {
                $h .= station_chip($s);
            }
            $h .= '</div>';
            if ($a['notes']) {
                $h .= '<p class="small muted">' . e($a['notes']) . '</p>';
            }
            if ($a['grade']) {
                $g = (int) $a['grade']['grade'];
                $h .= '<p class="my-grade"><span class="grade-pill tone-' . grade_tone($g) . '">' . $g . '<small>/100</small></span>' . ($a['grade']['remarks'] ? '<span class="small muted">' . e($a['grade']['remarks']) . '</span>' : '') . '</p>';
            } elseif ($a['ended']) {
                $h .= '<p class="small faint my-grade">Not graded yet</p>';
            }
        }
        $h .= '</article>';
    }
    $h .= '</div>';
    $h .= '<p class="muted small my-sum">' . $shifts . ' shift' . ($shifts === 1 ? '' : 's') . ' this week · ' . round($hours) . ' hours</p>';
    return $h;
}
