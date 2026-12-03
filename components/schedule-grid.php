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
    $tab = fn (string $v, string $ico, string $label, array $params) => '<a class="seg-link' . ($view === $v ? ' is-on' : '') . '" href="' . $q($params) . '"'
        . ($view === $v ? ' aria-current="page"' : '') . '>' . icon($ico) . $label . '</a>';
    $h = '<div class="sched-tools">';
    $h .= '<nav class="segmented" aria-label="Schedule view">'
        . $tab('today', 'clock', 'Today', ['view' => 'today'])
        . $tab('cafe', 'users', 'Café schedule', ['week' => $monday])
        . ($showMine ? $tab('me', 'user', 'View my schedule', ['week' => $monday, 'view' => 'me']) : '')
        . '</nav>';
    if ($view === 'today') {
        return $h . '<span class="grow"></span><span class="week">' . e(fmt_date(today(), 'l, F j')) . '</span></div>';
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
        'shift' => $a['shift_id'] ? (int) $a['shift_id'] : (!empty($a['is_whole_day']) ? 'whole' : ($a['start_time'] ? 'custom' : null)),
        'from' => $a['start_time'] ? substr($a['start_time'], 0, 5) : null, 'to' => $a['end_time'] ? substr($a['end_time'], 0, 5) : null, 'stations' => array_map(fn ($s) => (int) $s['station_id'], $a['stations']),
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
        // admins: any name opens that person's grade summary; staff: only their own name opens theirs
        $who = $admin || (int) $u['user_id'] === $meId
            ? '<button type="button" class="who-in who-btn" data-staff-summary="' . (int) $u['user_id'] . '" title="' . ((int) $u['user_id'] === $meId && !$admin ? 'See my grade summary' : 'See ' . e($u['first_name']) . '\'s grade summary') . '">' . $whoInner . '<span class="who-go">' . icon('chevron-right') . '</span></button>'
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

/**
 * Today: only today's shifts and stations. Your own day on top (staff), then who is on, grouped by shift.
 * Grades show for admins, and for staff only their own.
 */
function today_view(int $meId, bool $admin): string
{
    $today = today();
    $sched = schedule_week(week_start($today));
    $mine = null;
    $byShift = [];
    $leave = [];
    foreach ($sched['rows'] as $r) {
        $c = $r['cells'][$today] ?? null;
        if ((int) $r['user']['user_id'] === $meId) {
            $mine = ['row' => $r, 'cell' => $c];
        }
        if (!$c) {
            continue;
        }
        if ($c['duty_type'] === 'LEAVE') {
            $leave[] = $r['user']['name'];
            continue;
        }
        $key = ($c['shift']['start_time'] ?? '99') . '|' . ($c['shift']['shift_name'] ?? '');
        $byShift[$key][] = ['user' => $r['user'], 'cell' => $c];
    }
    ksort($byShift);
    $h = '';
    if ($mine) {
        $c = $mine['cell'];
        $h .= '<section class="today-me panel">';
        if (!$c) {
            $h .= '<div class="today-me-body"><span class="today-ico">' . icon('sun') . '</span><div><h2>You\'re off today</h2><p class="muted">Enjoy the day. Check the Café schedule for your next shift.</p></div></div>';
        } elseif ($c['duty_type'] === 'LEAVE') {
            $h .= '<div class="today-me-body"><span class="today-ico">' . icon('calendar') . '</span><div><h2>You\'re on leave today</h2>' . ($c['notes'] ? '<p class="muted">' . e($c['notes']) . '</p>' : '') . '</div></div>';
        } else {
            $start = strtotime($today . ' ' . $c['shift']['start_time']);
            $end = strtotime($today . ' ' . $c['shift']['end_time']);
            $now = time();
            $state = $now < $start ? 'Starts at ' . fmt_clock($c['shift']['start_time']) . ' (in ' . human_minutes((int) round(($start - $now) / 60)) . ')'
                : ($now < $end ? 'On shift now · ends at ' . fmt_clock($c['shift']['end_time']) . ' (' . human_minutes((int) round(($end - $now) / 60)) . ' left)' : 'Your shift has ended');
            $h .= '<div class="today-me-body"><span class="today-ico">' . icon('clock') . '</span><div class="grow"><p class="eyebrow">Your shift today</p>'
                . '<h2>' . e($c['shift']['shift_name']) . ' · ' . e(shift_span($c['shift'])) . '</h2>'
                . '<div class="duty-stations today-stations">' . implode('', array_map(fn ($st) => station_chip($st), $c['stations'])) . '</div>'
                . '<p class="today-state">' . e($state) . '</p>' . ($c['notes'] ? '<p class="small muted">' . e($c['notes']) . '</p>' : '') . '</div>';
            if ($c['grade']) {
                $g = (int) $c['grade']['grade'];
                $h .= '<span class="grade-pill tone-' . grade_tone($g) . '" title="' . e($c['grade']['remarks'] ?? '') . '">' . $g . '<small>/100</small></span>';
            }
            $h .= '</div>';
        }
        $h .= '</section>';
    }
    $h .= '<section class="panel today-roster"><div class="panel-head"><h2>Who\'s on today</h2><span class="muted small">' . array_sum(array_map('count', $byShift)) . ' on duty' . ($leave ? ' · ' . count($leave) . ' on leave' : '') . '</span></div>';
    if (!$byShift) {
        $h .= empty_state('No one is on the schedule today', $admin ? 'Assign today\'s shifts on the Café schedule.' : 'The café may be closed today.', '', 'calendar');
    }
    foreach ($byShift as $list) {
        $shift = $list[0]['cell']['shift'];
        $h .= '<div class="today-shift"><h3>' . e($shift['shift_name'] ?? 'Shift') . ' <span class="muted">' . e(shift_span($shift)) . '</span></h3><ul class="today-list">';
        foreach ($list as $x) {
            $c = $x['cell'];
            $isMe = (int) $x['user']['user_id'] === $meId;
            $grade = '';
            if ($c['grade'] && ($admin || $isMe)) {
                $g = (int) $c['grade']['grade'];
                $grade = '<span class="grade-pill tone-' . grade_tone($g) . '">' . $g . '<small>/100</small></span>';
            } elseif ($admin && $c['ended']) {
                $grade = '<button type="button" class="rate-pill" data-grade="' . (int) $c['assignment_id'] . '" data-who="' . e($x['user']['first_name']) . '" data-day="' . e(fmt_date($today, 'D M j')) . '">' . icon('star') . 'Rate</button>';
            }
            $h .= '<li class="' . ($isMe ? 'is-me' : '') . '"><span class="avatar avatar-sm">' . e(initials($x['user']['name'])) . '</span>'
                . '<div class="grow"><strong>' . e($x['user']['name']) . ($isMe ? ' <span class="faint">(you)</span>' : '') . '</strong>'
                . '<span class="duty-stations">' . implode('', array_map(fn ($st) => station_chip($st, true), $c['stations'])) . '</span></div>' . $grade . '</li>';
        }
        $h .= '</ul></div>';
    }
    if ($leave) {
        $h .= '<p class="small muted today-leave">On leave: ' . e(implode(', ', $leave)) . '</p>';
    }
    return $h . '</section>';
}

/**
 * Admins: every finished shift of the last four weeks that has no grade yet, oldest first, each with a Rate
 * button (scripts/pages/schedule-admin.js opens the grade pop-up).
 */
function grading_queue(): array
{
    $grades = index_by(rows('duty_grades'), 'assignment_id');
    $shifts = index_by(rows('shifts'), 'shift_id');
    $stations = index_by(rows('stations'), 'station_id');
    $links = group_by(live_rows('duty_assignment_stations'), 'assignment_id');
    $staff = index_by(staff_members(), 'user_id');
    $from = date('Y-m-d', strtotime('-28 days'));
    $out = [];
    foreach (live_rows('duty_assignments') as $a) {
        if ($a['duty_type'] !== 'WORK' || $a['duty_date'] < $from || isset($grades[$a['assignment_id']]) || !isset($staff[$a['staff_id']])) {
            continue;
        }
        $sh = duty_shift($a, $shifts);
        if (!shift_ended($a, $sh)) {
            continue;
        }
        $out[] = ['id' => (int) $a['assignment_id'], 'date' => $a['duty_date'], 'user' => $staff[$a['staff_id']], 'shift' => $sh,
            'stations' => array_values(array_filter(array_map(fn ($l) => $stations[$l['station_id']] ?? null, $links[$a['assignment_id']] ?? [])))];
    }
    usort($out, fn ($x, $y) => [$x['date'], $x['shift']['start_time'] ?? ''] <=> [$y['date'], $y['shift']['start_time'] ?? '']);
    return $out;
}

function grading_queue_panel(array $queue): string
{
    if (!$queue) {
        return '';
    }
    $n = count($queue);
    $h = '<details class="panel grade-queue"' . ($n <= 8 ? ' open' : '') . '><summary class="panel-head"><h2>' . icon('star') . $n . ' shift' . ($n === 1 ? '' : 's') . ' to grade</h2>'
        . '<span class="muted small">Finished in the last four weeks, oldest first</span></summary><ul class="today-list grade-queue-list">';
    foreach ($queue as $q) {
        $h .= '<li><span class="avatar avatar-sm">' . e(initials($q['user']['name'])) . '</span><div class="grow"><strong>' . e($q['user']['name']) . '</strong>'
            . '<small class="muted">' . e(fmt_date($q['date'], 'D, M j')) . ' · ' . e(($q['shift']['shift_name'] ?? '') . ' ' . shift_span($q['shift'])) . '</small>'
            . '<span class="duty-stations">' . implode('', array_map(fn ($st) => station_chip($st, true), $q['stations'])) . '</span></div>'
            . '<button type="button" class="rate-pill" data-grade="' . $q['id'] . '" data-who="' . e($q['user']['first_name']) . '" data-day="' . e(fmt_date($q['date'], 'D M j')) . '">' . icon('star') . 'Rate</button></li>';
    }
    return $h . '</ul></details>';
}
