@php
    $room ??= null;
@endphp
<div class="grid">
    <div>
        <label for="room_code">Mã phòng <span class="req">*</span></label>
        <input type="text" id="room_code" name="room_code" maxlength="20" value="{{ old('room_code', $room?->room_code) }}"
               class="form-control @error('room_code') is-invalid @enderror" placeholder="VD: A101" style="text-transform:uppercase;">
        <div class="hint">Viết IN HOA, không trùng, tối đa 20 ký tự.</div>
        @error('room_code')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label for="room_type_id">Loại phòng <span class="req">*</span></label>
        <select id="room_type_id" name="room_type_id" class="form-control @error('room_type_id') is-invalid @enderror">
            <option value="">— Chọn loại phòng —</option>
            @foreach ($roomTypes as $type)
                <option value="{{ $type->id }}" @selected((int) old('room_type_id', $room?->room_type_id) === $type->id)>
                    {{ $type->name }} · {{ $type->capacity }} khách · {{ number_format($type->price, 0, ',', '.') }} đ/đêm
                </option>
            @endforeach
        </select>
        @error('room_type_id')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label for="floor">Tầng <span class="req">*</span></label>
        <input type="number" id="floor" name="floor" min="1" max="50" value="{{ old('floor', $room?->floor ?? 1) }}"
               class="form-control @error('floor') is-invalid @enderror">
        @error('floor')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label for="status">Trạng thái <span class="req">*</span></label>
        <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
            @foreach (\App\Enums\RoomStatus::cases() as $status)
                <option value="{{ $status->value }}" @selected(old('status', $room?->status ?? 'available') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        @error('status')<div class="field-error">{{ $message }}</div>@enderror
    </div>
</div>
<div style="margin-top:14px;">
    <label for="note">Ghi chú phòng</label>
    <input type="text" id="note" name="note" maxlength="255" value="{{ old('note', $room?->note) }}"
           class="form-control @error('note') is-invalid @enderror" placeholder="VD: Hướng biển, gần thang máy, vòi sen yếu...">
    <div class="hint">Tình trạng, hướng nhìn, sự cố... Lễ tân thấy ghi chú này khi xếp phòng.</div>
    @error('note')<div class="field-error">{{ $message }}</div>@enderror
</div>
