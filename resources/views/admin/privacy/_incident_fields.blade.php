@php $dt = fn ($v) => $v ? $v->format('Y-m-d\TH:i') : ''; @endphp
<div class="field"><label for="title">Title</label><input id="title" name="title" required maxlength="200" value="{{ old('title', $incident?->title) }}"></div>
<div class="field"><label for="description">What happened</label><textarea id="description" name="description" rows="3" required>{{ old('description', $incident?->description) }}</textarea></div>
<div class="grid grid-2" style="gap:.8rem">
    <div class="field"><label for="discovered_at">Discovered</label><input id="discovered_at" type="datetime-local" name="discovered_at" required value="{{ old('discovered_at', $dt($incident?->discovered_at) ?: now()->format('Y-m-d\TH:i')) }}"></div>
    <div class="field"><label for="occurred_at">Occurred (if known)</label><input id="occurred_at" type="datetime-local" name="occurred_at" value="{{ old('occurred_at', $dt($incident?->occurred_at)) }}"></div>
</div>
<div class="field"><label for="data_involved">Personal data involved</label><input id="data_involved" name="data_involved" value="{{ old('data_involved', $incident?->data_involved) }}" placeholder="e.g. names, grades, student numbers"></div>
<div class="grid grid-2" style="gap:.8rem">
    <div class="field"><label for="affected_count">People affected</label><input id="affected_count" type="number" min="0" name="affected_count" value="{{ old('affected_count', $incident?->affected_count ?? 0) }}"></div>
    <div class="field" style="align-self:end"><label class="check"><input type="checkbox" name="involves_sensitive" value="1" @checked(old('involves_sensitive', $incident?->involves_sensitive))> Involves sensitive personal information</label></div>
</div>
<div class="field"><label for="cause">Cause</label><textarea id="cause" name="cause" rows="2">{{ old('cause', $incident?->cause) }}</textarea></div>
<div class="field"><label for="measures">Measures taken to contain it and reduce harm</label><textarea id="measures" name="measures" rows="2">{{ old('measures', $incident?->measures) }}</textarea></div>
