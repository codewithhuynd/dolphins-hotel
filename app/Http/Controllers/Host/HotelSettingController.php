<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Models\HotelSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HotelSettingController extends Controller
{
    public function index()
    {
        return view('host.hotel-settings.index', ['setting' => HotelSetting::current()]);
    }

    public function edit()
    {
        return view('host.hotel-settings.edit', ['setting' => HotelSetting::current()]);
    }

    public function update(Request $request)
    {
        $setting = HotelSetting::current();

        if (preg_match('/src\s*=\s*["\']\s*["\']/i', (string) $request->input('google_map_embed'))) {
            $request->merge(['google_map_embed' => null]);
        }

        $validated = $request->validate([
            'hotel_name' => ['nullable', 'string', 'max:150'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'deposit_percent' => ['required', 'numeric', 'between:1,99'],
            'hero_title' => ['required', 'string', 'max:255'],
            'hero_description' => ['required', 'string'],
            'hero_image' => ['nullable', 'image', 'max:4096'],

            'hotline' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'working_hours' => ['nullable', 'string', 'max:255'],
            'facebook_link' => ['nullable', 'url', 'max:255'],
            'google_map_link' => ['nullable', 'url', 'max:255'],
            'hotel_address' => ['nullable', 'string', 'max:255'],

            'google_map_embed' => ['nullable', 'string', 'max:2000', function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && ! HotelSetting::extractMapEmbedUrl($value)) {
                    $fail('Mã bản đồ không hợp lệ. Vui lòng dán mã nhúng (iframe) lấy từ Google Maps > Chia sẻ > Nhúng bản đồ.');
                }
            }],
        ], [
            'check_in_time.date_format' => 'Giờ nhận phòng không hợp lệ (định dạng HH:MM).',
            'check_out_time.date_format' => 'Giờ trả phòng không hợp lệ (định dạng HH:MM).',
            'hotel_name.max' => 'Tên khách sạn không được vượt quá 150 ký tự.',
        ]);

        // Không gửi thì giữ nguyên giá trị đang có.
        foreach (['hotel_name', 'check_in_time', 'check_out_time'] as $key) {
            if (blank($validated[$key] ?? null)) {
                unset($validated[$key]);
            }
        }

        if ($request->hasFile('hero_image')) {
            if ($setting->hero_image) {
                Storage::disk('public')->delete($setting->hero_image);
            }

            $validated['hero_image'] = $request->file('hero_image')->store(
                'hotel-settings',
                'public'
            );
        }

        $setting->update($validated);

        return redirect()
            ->route('host.hotel-settings.index')
            ->with('success', 'Đã lưu cài đặt khách sạn.');
    }
}
