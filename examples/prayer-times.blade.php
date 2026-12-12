{{-- Minimal display of a compact monthly timetable.
     Required view inputs: $month (list of core PrayerSchedule objects) and $zone (DateTimeZone).
     A default zone is supplied here so the snippet also renders standalone. --}}
@php($zone ??= new \DateTimeZone('Asia/Kuala_Lumpur'))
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
