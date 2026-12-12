{{-- Minimal display of a compact monthly timetable. ``$month`` is a list of core PrayerSchedule objects. --}}
<table>
    <thead>
        <tr><th>Day</th><th>Fajr</th><th>Dhuhr</th></tr>
    </thead>
    <tbody>
        @foreach ($month as $index => $schedule)
            @php($local = $schedule->forZone($zone))
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $local->timeFor(\AlFalaq\AlFalaq\Prayer\Enums\Prayer::FAJR)->format('H:i') }}</td>
                <td>{{ $local->timeFor(\AlFalaq\AlFalaq\Prayer\Enums\Prayer::DHUHR)->format('H:i') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
