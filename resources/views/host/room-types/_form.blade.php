@php
    $roomType ??= null;
@endphp
<div class="grid">
    <div>
        <label for="name">Tên loại phòng <span class="req">*</span></label>
        <input type="text" id="name" name="name" maxlength="100" value="{{ old('name', $roomType?->name) }}"
               class="form-control @error('name') is-invalid @enderror" placeholder="VD: Deluxe">
        @error('name')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label for="price">Giá mỗi đêm (VND) <span class="req">*</span></label>
        <input type="number" id="price" name="price" min="0" step="1000" value="{{ old('price', $roomType ? (int) $roomType->price : '') }}"
               class="form-control @error('price') is-invalid @enderror">
        @error('price')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label for="capacity">Sức chứa (khách) <span class="req">*</span></label>
        <input type="number" id="capacity" name="capacity" min="1" max="10" value="{{ old('capacity', $roomType?->capacity ?? 2) }}"
               class="form-control @error('capacity') is-invalid @enderror">
        @error('capacity')<div class="field-error">{{ $message }}</div>@enderror
    </div>
</div>
<div style="margin-top:14px;">
    <label for="description">Mô tả</label>
    <textarea id="description" name="description" rows="4" class="form-control @error('description') is-invalid @enderror">{{ old('description', $roomType?->description) }}</textarea>
    @error('description')<div class="field-error">{{ $message }}</div>@enderror
</div>
<div style="margin-top:14px;">
    <label for="images">Ảnh (tối đa 10 ảnh, mỗi ảnh ≤ 5MB)</label>
    <input type="file" id="images" name="images[]" accept="image/*" multiple class="form-control">
    @error('images')<div class="field-error">{{ $message }}</div>@enderror
    @error('images.*')<div class="field-error">{{ $message }}</div>@enderror
</div>
<label class="check" style="margin-top:14px;">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $roomType?->is_active ?? true))>
    Đang nhận đặt phòng
</label>
