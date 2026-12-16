<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Http\Requests\TitleDescriptionRequest;
use App\Models\AboutSection;

class AboutSectionController extends Controller
{
    public function index()
    {
        $sections = AboutSection::latest()->get();

        return view('host.about-sections.index', compact('sections'));
    }

    public function create()
    {
        return view('host.about-sections.create');
    }

    public function store(TitleDescriptionRequest $request)
    {
        $validated = $request->validated();

        AboutSection::create($validated);

        return redirect()
            ->route('host.about-sections.index')
            ->with('success', 'Đã thêm mục giới thiệu.');
    }

    public function edit(AboutSection $about_section)
    {
        return view('host.about-sections.edit', compact('about_section'));
    }

    public function update(TitleDescriptionRequest $request, AboutSection $about_section)
    {
        $validated = $request->validated();

        $about_section->update($validated);

        return redirect()
            ->route('host.about-sections.index')
            ->with('success', 'Đã cập nhật mục giới thiệu.');
    }

    public function destroy(AboutSection $about_section)
    {
        $about_section->delete();

        return back()->with('success', 'Đã xoá mục giới thiệu.');
    }
}
