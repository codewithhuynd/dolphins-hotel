<?php

namespace App\Http\Controllers;

use App\Models\AboutSection;
use App\Models\HotelSetting;
use App\Models\Room;
use App\Models\Service;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['keyword' => ['nullable', 'string', 'max:100']]);

        $hotelSetting = HotelSetting::current();

        $aboutSections = collect();
        $services = collect();
        $rooms = collect();
        $roomCount = 0;

        try {
            $aboutSections = AboutSection::latest()->get();
            $services = Service::latest()->get();
        } catch (\Throwable $e) {
        }

        try {
            $query = Room::with('images')->bookable()->filter($request->query());

            $roomCount = Room::count();
            $rooms = $query->take(6)->get();
        } catch (\Throwable $e) {
            $rooms = collect();
            $roomCount = 0;
        }

        return view('home', compact(
            'rooms',
            'hotelSetting',
            'aboutSections',
            'services',
            'roomCount'
        ));
    }
}
