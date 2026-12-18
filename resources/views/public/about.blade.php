<x-layouts::public :title="__('pitmetric.about.title')" :description="__('pitmetric.about.description')">
    <div class="pm-editorial-page pm-about-editorial">
        <section class="pm-editorial-hero border-b border-white/10">
            <div class="mx-auto grid max-w-7xl gap-12 px-5 py-16 sm:py-20 lg:grid-cols-[1.1fr_.72fr] lg:items-center lg:gap-20 lg:px-8 lg:py-24">
                <div>
                    <p class="pm-editorial-kicker">{{ __('pitmetric.about.creator') }}</p>
                    <div class="mt-5 max-w-3xl border-t border-white/15 pt-7">
                        <h1 class="pm-editorial-display text-white">Simone Butticè</h1>
                        <p class="mt-4 text-base font-semibold uppercase tracking-[0.08em] text-zinc-300 sm:text-lg">{{ __('pitmetric.about.role_title') }}</p>
                        <p class="pm-editorial-copy mt-7 max-w-2xl text-base leading-8 text-zinc-300 sm:text-lg">{{ __('pitmetric.about.role') }}</p>
                    </div>

                    <div class="mt-9 grid max-w-2xl border-y border-white/10 sm:grid-cols-2">
                        <a href="mailto:simonebuttice05@gmail.com" class="group py-5 pr-5 sm:border-r sm:border-white/10">
                            <span class="pm-editorial-meta">Email</span>
                            <span class="mt-2 block break-all text-sm font-semibold text-white transition group-hover:text-[#ff625e]">simonebuttice05@gmail.com</span>
                        </a>
                        <div class="border-t border-white/10 py-5 sm:border-t-0 sm:pl-5">
                            <span class="pm-editorial-meta">{{ __('pitmetric.about.location_label') }}</span>
                            <span class="mt-2 block text-sm font-semibold text-white">{{ __('pitmetric.about.location') }}</span>
                            <span class="mt-2 block text-xs leading-5 text-zinc-400">{{ __('pitmetric.about.availability') }}</span>
                        </div>
                    </div>

                    {{-- From Uiverse.io by alshahwan - https://uiverse.io/alshahwan/sour-baboon-86
                         MIT License, Copyright (c) alshahwan (Mohammad Alshahwan) --}}
                    <a href="https://it.linkedin.com/in/simone-buttice-b8a73523a" target="_blank" rel="noopener noreferrer" aria-label="{{ __('pitmetric.about.linkedin_label') }}" class="pm-about-linkedin mt-5">
                        <span>{{ __('pitmetric.about.linkedin_follow') }}</span>
                        <svg viewBox="0 0 16 16" fill="currentColor" height="16" width="16" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                            <path d="M0 1.146C0 .513.526 0 1.175 0h13.65C15.474 0 16 .513 16 1.146v13.708c0 .633-.526 1.146-1.175 1.146H1.175C.526 16 0 15.487 0 14.854V1.146zm4.943 12.248V6.169H2.542v7.225h2.401zm-1.2-8.212c.837 0 1.358-.554 1.358-1.248-.015-.709-.52-1.248-1.342-1.248-.822 0-1.359.54-1.359 1.248 0 .694.521 1.248 1.327 1.248h.016zm4.908 8.212V9.359c0-.216.016-.432.08-.586.173-.431.568-.878 1.232-.878.869 0 1.216.662 1.216 1.634v3.865h2.401V9.25c0-2.22-1.184-3.252-2.764-3.252-1.274 0-1.845.7-2.165 1.193v.025h-.016a5.54 5.54 0 0 1 .016-.025V6.169h-2.4c.03.678 0 7.225 0 7.225h2.4z"></path>
                        </svg>
                    </a>
                </div>

                <figure class="pm-editorial-portrait mx-auto w-full max-w-[390px] lg:mx-0 lg:justify-self-end">
                    <div class="relative overflow-hidden border border-white/12 bg-[#0d1014]">
                        <div class="absolute left-0 top-0 z-10 h-[3px] w-24 bg-[#E10600]"></div>
                        <img src="{{ asset('media/simone-buttice-profile.webp') }}" alt="{{ __('pitmetric.about.image_alt') }}" class="aspect-[4/5] w-full object-cover object-[50%_24%]" loading="eager" fetchpriority="high">
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/95 via-black/58 to-transparent px-5 pb-5 pt-20">
                            <p class="pm-editorial-meta text-[#ff625e]">{{ __('pitmetric.about.creator') }}</p>
                            <p class="mt-2 text-lg font-semibold text-white">Simone Butticè</p>
                        </div>
                    </div>
                </figure>
            </div>
        </section>

        <section class="mx-auto max-w-7xl px-5 py-16 lg:px-8 lg:py-24">
            <div class="grid gap-14 lg:grid-cols-[.72fr_1.28fr] lg:gap-20">
                <aside class="lg:sticky lg:top-28 lg:self-start">
                    <p class="pm-editorial-kicker">{{ __('pitmetric.about.stack_label') }}</p>
                    <div class="mt-6 border-t border-white/15">
                        @foreach ([
                            [__('pitmetric.about.backend'), __('pitmetric.about.backend_copy')],
                            [__('pitmetric.about.frontend'), __('pitmetric.about.frontend_copy')],
                            [__('pitmetric.about.database'), __('pitmetric.about.database_copy')],
                            [__('pitmetric.about.mobile_tools'), __('pitmetric.about.mobile_tools_copy')],
                            [__('pitmetric.about.seo'), __('pitmetric.about.seo_copy')],
                        ] as [$heading, $copy])
                            <div class="border-b border-white/10 py-5">
                                <h2 class="text-xs font-bold uppercase tracking-[0.1em] text-white">{{ $heading }}</h2>
                                <p class="pm-editorial-copy mt-2 text-sm leading-6 text-zinc-400">{{ $copy }}</p>
                            </div>
                        @endforeach
                    </div>
                </aside>

                <div>
                    <section>
                        <div class="flex items-baseline justify-between gap-5 border-b border-white/15 pb-4">
                            <p class="pm-editorial-kicker">{{ __('pitmetric.about.experience') }}</p>
                            <span class="pm-editorial-meta">{{ __('pitmetric.about.present') }}</span>
                        </div>
                        <h2 class="pm-editorial-section-title mt-7 text-white">Junior Software Developer · Edisoft</h2>
                        <p class="pm-editorial-copy mt-5 leading-7 text-zinc-300">{{ __('pitmetric.about.experience_copy') }}</p>

                        <div class="mt-8 border-t border-white/10">
                            @foreach ([
                                [__('pitmetric.about.exp_1_title'), __('pitmetric.about.exp_1')],
                                [__('pitmetric.about.exp_2_title'), __('pitmetric.about.exp_2')],
                                [__('pitmetric.about.exp_3_title'), __('pitmetric.about.exp_3')],
                                [__('pitmetric.about.exp_4_title'), __('pitmetric.about.exp_4')],
                                [__('pitmetric.about.exp_5_title'), __('pitmetric.about.exp_5')],
                                [__('pitmetric.about.exp_6_title'), __('pitmetric.about.exp_6')],
                            ] as [$heading, $experience])
                                <div class="grid gap-3 border-b border-white/10 py-4 sm:grid-cols-[minmax(0,8.5rem)_minmax(0,1fr)]">
                                    <h3 class="text-sm font-semibold leading-6 text-white">{{ $heading }}</h3>
                                    <p class="pm-editorial-copy text-sm leading-6 text-zinc-300">{{ $experience }}</p>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    <section class="mt-16 border-l-2 border-[#E10600] pl-6 sm:pl-8">
                        <div class="flex flex-wrap items-baseline justify-between gap-3 border-b border-white/15 pb-4">
                            <p class="text-xs font-bold uppercase tracking-[0.1em] text-zinc-300">{{ __('pitmetric.about.why') }}</p>
                            <span class="pm-editorial-meta">{{ __('pitmetric.about.project_period') }}</span>
                        </div>
                        <h2 class="pm-editorial-section-title mt-7 text-white">{{ __('pitmetric.about.why_title') }}</h2>
                        <p class="mt-3 text-sm font-semibold text-zinc-300">{{ __('pitmetric.about.project_role') }}</p>
                        <p class="pm-editorial-copy mt-5 max-w-3xl leading-7 text-zinc-300">{{ __('pitmetric.about.why_copy') }}</p>
                        <div class="mt-7 border-t border-white/10">
                            @foreach ([
                                [__('pitmetric.about.project_product_title'), __('pitmetric.about.project_product_copy')],
                                [__('pitmetric.about.project_seo_title'), __('pitmetric.about.project_seo_copy')],
                                [__('pitmetric.about.project_feedback_title'), __('pitmetric.about.project_feedback_copy')],
                            ] as [$heading, $projectCopy])
                                <div class="grid gap-3 border-b border-white/10 py-4 sm:grid-cols-[minmax(0,8.5rem)_minmax(0,1fr)]">
                                    <h3 class="text-sm font-semibold leading-6 text-white">{{ $heading }}</h3>
                                    <p class="pm-editorial-copy text-sm leading-6 text-zinc-300">{{ $projectCopy }}</p>
                                </div>
                            @endforeach
                        </div>
                        <p class="mt-5 text-xs font-bold uppercase tracking-[0.1em] text-zinc-300">{{ __('pitmetric.about.stack_label') }}</p>
                        <p class="mt-2 text-sm leading-6 text-zinc-400">Laravel · Livewire · Blade · Eloquent · Sanctum · Tailwind CSS · SQLite · Pest</p>
                    </section>

                    <section class="mt-16 grid border-y border-white/10 md:grid-cols-2">
                        <div class="py-7 pr-0 md:border-r md:border-white/10 md:pr-8">
                            <p class="pm-editorial-kicker">{{ __('pitmetric.about.education') }}</p>
                            <h2 class="mt-4 text-lg font-semibold text-white">{{ __('pitmetric.about.diploma') }}</h2>
                            <p class="pm-editorial-copy mt-3 text-sm leading-6 text-zinc-400">Istituto Tecnico Industriale Statale “Mario Delpozzo” · Cuneo<br>2019 — 2024</p>
                        </div>
                        <div class="border-t border-white/10 py-7 md:border-t-0 md:pl-8">
                            <p class="pm-editorial-kicker">{{ __('pitmetric.about.languages') }}</p>
                            <dl class="mt-4 space-y-3 text-sm">
                                <div class="flex justify-between gap-5"><dt class="font-semibold text-white">{{ __('pitmetric.about.italian_language') }}</dt><dd class="text-zinc-400">{{ __('pitmetric.about.native') }}</dd></div>
                                <div class="flex justify-between gap-5"><dt class="font-semibold text-white">{{ __('pitmetric.about.english_language') }}</dt><dd class="text-right text-zinc-400">B2+ · {{ __('pitmetric.about.professional') }}</dd></div>
                            </dl>
                        </div>
                    </section>

                    <p class="pm-editorial-copy mt-6 text-sm leading-6 text-zinc-500"><span class="font-semibold text-zinc-400">{{ __('pitmetric.about.interests') }}</span> · {{ __('pitmetric.about.interests_copy') }}</p>
                </div>
            </div>
        </section>
    </div>
</x-layouts::public>
