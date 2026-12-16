<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Http\Requests\TitleDescriptionRequest;
use App\Models\Service;

class ServiceController extends Controller
{
    public function index()
    {
        $services = Service::latest()->get();

        return view('host.services.index', compact('services'));
    }

    public function create()
    {
        return view('host.services.create');
    }

    public function store(TitleDescriptionRequest $request)
    {
        $validated = $request->validated();

        Service::create($validated);

        return redirect()
            ->route('host.services.index')
            ->with('success', 'Đã thêm dịch vụ.');
    }

    public function edit(Service $service)
    {
        return view('host.services.edit', compact('service'));
    }

    public function update(TitleDescriptionRequest $request, Service $service)
    {
        $validated = $request->validated();

        $service->update($validated);

        return redirect()
            ->route('host.services.index')
            ->with('success', 'Đã cập nhật dịch vụ.');
    }

    public function destroy(Service $service)
    {
        $service->delete();

        return back()->with('success', 'Đã xoá dịch vụ.');
    }
}
