<?php
/**
 * TrustedSWIETO - Kalendarz Nietypowych Świąt
 * Wersja PHP (darmowa, bez logowania)
 *
 * Kalendarz miesięczny z nawigacją, bez wyszukiwarki dat
 */

// Initialize session for header (optional login display)
session_start();

// Load labs auth for header user info (optional)
@require_once dirname(dirname(dirname(__DIR__))) . '/wp-content/themes/kadence-child/labs-auth.php';
$labs_user = null;
if (function_exists('labs_is_logged_in') && labs_is_logged_in()) {
    $labs_user = labs_get_current_user();
}

// Get parameters
$lang = $_GET['lang'] ?? 'pl';
$lang = in_array($lang, ['pl', 'en']) ? $lang : 'pl';

$currentYear = (int)date('Y');
$currentMonth = (int)date('m');
$currentDay = (int)date('d');

$year = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;
$month = isset($_GET['month']) ? (int)$_GET['month'] : $currentMonth;

// Validate year/month
$year = max($currentYear - 5, min($currentYear + 5, $year));
$month = max(1, min(12, $month));

// Calculate prev/next month
$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}

$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}

// Month names
$monthsPL = ['', 'Styczeń', 'Luty', 'Marzec', 'Kwiecień', 'Maj', 'Czerwiec', 'Lipiec', 'Sierpień', 'Wrzesień', 'Październik', 'Listopad', 'Grudzień'];
$monthsEN = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$months = $lang === 'pl' ? $monthsPL : $monthsEN;

$daysPL = ['Pon', 'Wt', 'Śr', 'Czw', 'Pt', 'Sob', 'Ndz'];
$daysEN = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$days = $lang === 'pl' ? $daysPL : $daysEN;

// Get days in month and first day
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$firstDayOfMonth = date('N', mktime(0, 0, 0, $month, 1, $year)); // 1=Monday, 7=Sunday

// Function to get holidays for a date (internal call)
function getHolidaysForDate($year, $month, $day, $lang) {
    $dateStr = sprintf('%04d%02d%02d', $year, $month, $day);

    // Build internal URL
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $apiUrl = "$protocol://$host/labs/trustedswieto/?date=$dateStr&lang=$lang&internal=1";

    $context = stream_context_create([
        'http' => [
            'timeout' => 2,
            'header' => "X-Internal-Request: trustedswieto-calendar\r\n"
        ]
    ]);

    $response = @file_get_contents($apiUrl, false, $context);
    if ($response) {
        $data = json_decode($response, true);
        return $data['all_holidays'] ?? [];
    }
    return [];
}

// Pre-fetch holidays for visible days (batch)
$holidaysCache = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
    $holidaysCache[$d] = getHolidaysForDate($year, $month, $d, $lang);
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TrustedSWIĘTO - <?= $lang === 'pl' ? 'Kalendarz Nietypowych Świąt' : 'Unusual Holidays Calendar' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #7c3aed, #9333ea, #4f46e5);
            min-height: 100vh;
            padding: 0;
        }

        body.labs-page {
            padding-top: 0;
        }

        .container {
            max-width: 850px;
            margin: 0 auto;
            padding: 1.5rem 1rem 2rem;
        }

        .header {
            text-align: center;
            margin-bottom: 1.5rem;
        }

        .header h1 {
            color: white;
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }

        .header p {
            color: rgba(255,255,255,0.8);
        }

        .lang-toggle {
            display: flex;
            justify-content: center;
            margin-bottom: 1.5rem;
        }

        .lang-toggle-inner {
            display: inline-flex;
            background: rgba(255,255,255,0.2);
            border-radius: 0.5rem;
            padding: 0.25rem;
        }

        .lang-btn {
            padding: 0.5rem 1rem;
            border: none;
            background: transparent;
            color: white;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            border-radius: 0.375rem;
            text-decoration: none;
            transition: background 0.2s;
        }

        .lang-btn.active {
            background: white;
            color: #7c3aed;
        }

        .lang-btn:hover:not(.active) {
            background: rgba(255,255,255,0.1);
        }

        .calendar-card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
            overflow: hidden;
        }

        .calendar-nav {
            background: linear-gradient(to right, #8b5cf6, #a855f7);
            padding: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .nav-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 0.5rem;
            cursor: pointer;
            font-size: 1.25rem;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: background 0.2s;
        }

        .nav-btn:hover {
            background: rgba(255,255,255,0.3);
        }

        .nav-title {
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }

        .nav-select {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 0.5rem 0.75rem;
            border-radius: 0.5rem;
            font-weight: 600;
            cursor: pointer;
            font-size: 1rem;
        }

        .nav-select option {
            color: #333;
        }

        .calendar-grid {
            padding: 0.75rem;
            overflow-x: auto;
        }

        .day-headers {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 0.25rem;
            margin-bottom: 0.5rem;
        }

        .day-header {
            text-align: center;
            font-size: 0.875rem;
            font-weight: 600;
            color: #6b7280;
            padding: 0.5rem;
        }

        .days-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 0.25rem;
        }

        .day-cell {
            min-height: 90px;
            min-width: 0;
            padding: 0.375rem;
            border-radius: 0.5rem;
            border: 1px solid #e5e7eb;
            background: white;
            cursor: pointer;
            transition: all 0.2s;
            overflow: hidden;
        }

        .day-cell:hover {
            border-color: #a78bfa;
            background: #f5f3ff;
        }

        .day-cell.empty {
            background: #f9fafb;
            border-color: transparent;
            cursor: default;
        }

        .day-cell.today {
            background: #fef3c7;
            border-color: #f59e0b;
            box-shadow: 0 0 0 2px #fbbf24;
        }

        .day-cell.selected {
            background: #ede9fe;
            border-color: #8b5cf6;
            box-shadow: 0 0 0 2px #a78bfa;
        }

        .day-number {
            font-size: 0.875rem;
            font-weight: 700;
            color: #374151;
            margin-bottom: 0.25rem;
        }

        .day-cell.today .day-number {
            color: #b45309;
        }

        .day-holidays {
            display: flex;
            flex-direction: column;
            gap: 0.125rem;
            max-height: 55px;
            overflow: hidden;
        }

        .holiday-tag {
            font-size: 0.625rem;
            line-height: 1.2;
            padding: 0.125rem 0.25rem;
            background: #ede9fe;
            color: #6d28d9;
            border-radius: 0.25rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .holiday-more {
            font-size: 0.625rem;
            color: #6b7280;
        }

        .selected-day {
            border-top: 1px solid #e5e7eb;
            background: linear-gradient(to right, #f5f3ff, #faf5ff);
            padding: 1.5rem;
            display: none;
        }

        .selected-day.visible {
            display: block;
        }

        .selected-day-inner {
            display: flex;
            gap: 1rem;
            align-items: flex-start;
        }

        .selected-day-number {
            width: 4rem;
            height: 4rem;
            background: #7c3aed;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            font-weight: 700;
            flex-shrink: 0;
        }

        .selected-day-info {
            flex: 1;
        }

        .selected-day-date {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 0.25rem;
        }

        .selected-day-holiday {
            font-size: 1.25rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 0.75rem;
        }

        .selected-day-all {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .selected-holiday-tag {
            padding: 0.375rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.875rem;
        }

        .selected-holiday-tag.main {
            background: #7c3aed;
            color: white;
        }

        .selected-holiday-tag.other {
            background: white;
            color: #374151;
            border: 1px solid #d1d5db;
        }

        .footer {
            text-align: center;
            margin-top: 1.5rem;
            color: rgba(255,255,255,0.6);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        @media (max-width: 640px) {
            .day-cell {
                min-height: 60px;
                padding: 0.25rem;
            }

            .day-holidays {
                max-height: 35px;
            }

            .holiday-tag {
                font-size: 0.5rem;
            }

            .selected-day-inner {
                flex-direction: column;
            }
        }
    </style>
</head>
<body class="labs-page">
<?php include dirname(__DIR__) . '/includes/header.php'; ?>

    <div class="container">
        <div class="header">
            <h1>
                <span>&#127881;</span>
                TrustedSWIĘTO
                <span>&#127881;</span>
            </h1>
            <p><?= $lang === 'pl' ? 'Kalendarz nietypowych świąt' : 'Calendar of unusual holidays' ?></p>
        </div>

        <div class="lang-toggle">
            <div class="lang-toggle-inner">
                <a href="?lang=pl&year=<?= $year ?>&month=<?= $month ?>" class="lang-btn <?= $lang === 'pl' ? 'active' : '' ?>">&#127477;&#127473; Polski</a>
                <a href="?lang=en&year=<?= $year ?>&month=<?= $month ?>" class="lang-btn <?= $lang === 'en' ? 'active' : '' ?>">&#127468;&#127463; English</a>
            </div>
        </div>

        <div class="calendar-card">
            <div class="calendar-nav">
                <a href="?lang=<?= $lang ?>&year=<?= $prevYear ?>&month=<?= $prevMonth ?>" class="nav-btn">&larr;</a>

                <div class="nav-title">
                    <select class="nav-select" onchange="location.href='?lang=<?= $lang ?>&year=<?= $year ?>&month='+this.value">
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= $months[$m] ?></option>
                        <?php endfor; ?>
                    </select>

                    <select class="nav-select" onchange="location.href='?lang=<?= $lang ?>&year='+this.value+'&month=<?= $month ?>'">
                        <?php for ($y = $currentYear - 5; $y <= $currentYear + 5; $y++): ?>
                            <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <a href="?lang=<?= $lang ?>&year=<?= $nextYear ?>&month=<?= $nextMonth ?>" class="nav-btn">&rarr;</a>
            </div>

            <div class="calendar-grid">
                <div class="day-headers">
                    <?php foreach ($days as $dayName): ?>
                        <div class="day-header"><?= $dayName ?></div>
                    <?php endforeach; ?>
                </div>

                <div class="days-grid">
                    <?php
                    // Empty cells before first day
                    for ($i = 1; $i < $firstDayOfMonth; $i++):
                    ?>
                        <div class="day-cell empty"></div>
                    <?php endfor; ?>

                    <?php
                    // Days of month
                    for ($d = 1; $d <= $daysInMonth; $d++):
                        $isToday = ($year === $currentYear && $month === $currentMonth && $d === $currentDay);
                        $dayHolidays = $holidaysCache[$d] ?? [];
                        $holidaysJson = htmlspecialchars(json_encode($dayHolidays, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
                    ?>
                        <div class="day-cell <?= $isToday ? 'today' : '' ?>"
                             data-day="<?= $d ?>"
                             data-holidays="<?= $holidaysJson ?>"
                             onclick="selectDay(this, <?= $d ?>, <?= $holidaysJson ?>)">
                            <div class="day-number"><?= $d ?></div>
                            <div class="day-holidays">
                                <?php
                                $showCount = min(2, count($dayHolidays));
                                for ($h = 0; $h < $showCount; $h++):
                                ?>
                                    <div class="holiday-tag" title="<?= htmlspecialchars($dayHolidays[$h]) ?>"><?= htmlspecialchars($dayHolidays[$h]) ?></div>
                                <?php endfor; ?>
                                <?php if (count($dayHolidays) > 2): ?>
                                    <div class="holiday-more">+<?= count($dayHolidays) - 2 ?> <?= $lang === 'pl' ? 'więcej' : 'more' ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <div class="selected-day" id="selectedDay">
                <div class="selected-day-inner">
                    <div class="selected-day-number" id="selectedDayNumber"></div>
                    <div class="selected-day-info">
                        <div class="selected-day-date" id="selectedDayDate"></div>
                        <div class="selected-day-holiday" id="selectedDayHoliday"></div>
                        <div class="selected-day-all" id="selectedDayAll"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="footer">
            Conceived and developed by TrustedONE Labs &copy; 2025
        </div>
    </div>

    <script>
        const lang = '<?= $lang ?>';
        const year = <?= $year ?>;
        const month = <?= $month ?>;
        const months = <?= json_encode($lang === 'pl' ? $monthsPL : $monthsEN) ?>;

        let currentSelected = null;

        function selectDay(element, day, holidays) {
            // Remove previous selection
            if (currentSelected) {
                currentSelected.classList.remove('selected');
            }

            // Add new selection
            element.classList.add('selected');
            currentSelected = element;

            // Show details
            const panel = document.getElementById('selectedDay');
            const dateObj = new Date(year, month - 1, day);
            const dateStr = dateObj.toLocaleDateString(lang === 'pl' ? 'pl-PL' : 'en-US', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });

            document.getElementById('selectedDayNumber').textContent = day;
            document.getElementById('selectedDayDate').textContent = dateStr;

            if (holidays.length === 0) {
                document.getElementById('selectedDayHoliday').textContent = lang === 'pl' ? 'Dzisiaj jest Twoje święto!' : 'Today is your day!';
                document.getElementById('selectedDayAll').innerHTML = '';
            } else {
                document.getElementById('selectedDayHoliday').textContent = holidays[0];

                if (holidays.length > 1) {
                    const allHtml = holidays.map((h, i) =>
                        `<span class="selected-holiday-tag ${i === 0 ? 'main' : 'other'}">${h}</span>`
                    ).join('');
                    document.getElementById('selectedDayAll').innerHTML = allHtml;
                } else {
                    document.getElementById('selectedDayAll').innerHTML = '';
                }
            }

            panel.classList.add('visible');
        }

        // Select today by default if visible
        document.addEventListener('DOMContentLoaded', function() {
            const today = document.querySelector('.day-cell.today');
            if (today) {
                const day = parseInt(today.dataset.day);
                const holidays = JSON.parse(today.dataset.holidays);
                selectDay(today, day, holidays);
            }
        });
    </script>
</body>
</html>
