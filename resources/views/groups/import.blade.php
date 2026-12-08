<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            <a href="{{ route('dashboard') }}" class="text-blue-500 hover:underline">Semesters</a> / 
            <a href="{{ route('semesters.show', $group->semester) }}" class="text-blue-500 hover:underline">{{ $group->semester->name }}</a> / 
            <a href="{{ route('groups.show', $group) }}" class="text-blue-500 hover:underline">{{ $group->name }}</a> / 
            {{ __('Import Attendance') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form action="{{ route('groups.import.store', $group) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                        @csrf

                        <!-- PDF Upload (week number and date are read from it automatically) -->
                        <div>
                            <x-input-label for="pdf_file" :value="__('Upload Attendance PDF for ' . $group->name)" />
                            <input id="pdf_file" name="pdf_file" type="file" accept=".pdf" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm p-2" required autofocus>
                            <p id="pdf_detect_status" class="mt-1 text-xs text-gray-500">Week number and session date will be filled in from the PDF. You can still edit them.</p>
                            <x-input-error class="mt-2" :messages="$errors->get('pdf_file')" />
                        </div>

                        <!-- Week Number -->
                        <div>
                            <x-input-label for="week_number" :value="__('Week Number')" />
                            <x-text-input id="week_number" name="week_number" type="number" class="mt-1 block w-full" required min="1" max="52" :value="old('week_number')" />
                            <x-input-error class="mt-2" :messages="$errors->get('week_number')" />
                        </div>

                        <!-- Session Date -->
                        <div>
                            <x-input-label for="session_date" :value="__('Session Date')" />
                            <x-text-input id="session_date" name="session_date" type="date" class="mt-1 block w-full" required :value="old('session_date')" />
                            <x-input-error class="mt-2" :messages="$errors->get('session_date')" />
                        </div>

                        <div class="flex items-center gap-4">
                            <x-primary-button>{{ __('Upload and Parse') }}</x-primary-button>
                        </div>
                    </form>

                    @if(session('error'))
                        <div class="mt-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded">
                            {{ session('error') }}
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <script>
        // When a PDF is chosen, read its week number and date and fill in the form.
        (function () {
            var fileInput = document.getElementById('pdf_file');
            var weekInput = document.getElementById('week_number');
            var dateInput = document.getElementById('session_date');
            var status = document.getElementById('pdf_detect_status');
            var token = document.querySelector('input[name="_token"]').value;
            var setStatus = function (text, cls) {
                status.textContent = text;
                status.className = 'mt-1 text-xs ' + cls;
            };

            fileInput.addEventListener('change', function () {
                var file = fileInput.files[0];
                if (!file) return;

                var data = new FormData();
                data.append('pdf_file', file);
                setStatus('Reading PDF…', 'text-gray-500');

                fetch(@json(route('groups.import.preview', $group)), {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                    body: data,
                })
                    .then(function (res) {
                        return res.json().then(function (body) {
                            if (!res.ok) throw new Error(body.message || 'Could not read this PDF.');
                            return body;
                        });
                    })
                    .then(function (info) {
                        var found = [];
                        if (info.week_number) { weekInput.value = info.week_number; found.push('week ' + info.week_number); }
                        if (info.session_date) { dateInput.value = info.session_date; found.push('date ' + info.session_date); }

                        var missing = [];
                        if (!info.week_number) missing.push('week number');
                        if (!info.session_date) missing.push('session date');

                        if (!missing.length) {
                            setStatus('Detected ' + found.join(' and ') + ' from the PDF. Check them before uploading.', 'text-green-600');
                        } else {
                            setStatus((found.length ? 'Detected ' + found.join(' and ') + '. ' : '') + 'Could not find the ' + missing.join(' or ') + ' in the PDF. Please enter it manually.', 'text-amber-600');
                        }
                    })
                    .catch(function (err) {
                        setStatus(err.message + ' Please enter the week number and date manually.', 'text-red-600');
                    });
            });
        })();
    </script>
</x-app-layout>
