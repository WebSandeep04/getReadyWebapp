@props([
    'mapId' => 'gmap_picker',
    'latInputId' => 'latitude',
    'lngInputId' => 'longitude',
    'addressInputId' => null,
    'initialLat' => null,
    'initialLng' => null,
    'height' => '220px',
])

@php
    $gmapsKey = config('services.google_maps.api_key');
    $defaultLat = $initialLat ?: 19.0760;
    $defaultLng = $initialLng ?: 72.8777;
@endphp

<div class="google-map-picker-wrapper mt-2">
    @if(!empty($gmapsKey))
        <div id="{{ $mapId }}" style="width: 100%; height: {{ $height }}; border-radius: 8px; border: 1px solid #dee2e6;"></div>
        <small class="text-muted d-block mt-1">Click on the map or drag the pin to set the exact location.</small>
    @else
        <div id="{{ $mapId }}_embed_box" style="{{ ($initialLat && $initialLng) ? '' : 'display:none;' }}">
            <iframe id="{{ $mapId }}_iframe"
                    width="100%"
                    height="{{ $height }}"
                    style="border: 1px solid #dee2e6; border-radius: 8px;"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    src="{{ ($initialLat && $initialLng) ? "https://maps.google.com/maps?q={$initialLat},{$initialLng}&z=15&output=embed" : '' }}">
            </iframe>
        </div>
        <small class="text-muted d-block mt-1">
            <i class="bi bi-map me-1"></i> Google Map preview updates when GPS is captured. (Set <code>GOOGLE_MAPS_API_KEY</code> in <code>.env</code> for interactive pin &amp; autocomplete.)
        </small>
    @endif
</div>

@once
    @if(!empty($gmapsKey))
        <script>
            window._gmapPickers = window._gmapPickers || {};
            window._gmapQueue = window._gmapQueue || [];
            window._gmapLoaded = false;

            window.initGoogleMapPickers = function() {
                window._gmapLoaded = true;
                window._gmapQueue.forEach(fn => fn());
                window._gmapQueue = [];
            };

            window.updateGoogleMapPicker = function(mapId, lat, lng) {
                const picker = window._gmapPickers[mapId];
                if (picker && lat && lng) {
                    const pos = new google.maps.LatLng(parseFloat(lat), parseFloat(lng));
                    picker.marker.setPosition(pos);
                    picker.map.setCenter(pos);
                    picker.map.setZoom(15);
                }
            };
        </script>
        <script src="https://maps.googleapis.com/maps/api/js?key={{ $gmapsKey }}&libraries=places&callback=initGoogleMapPickers" async defer></script>
    @else
        <script>
            window.updateGoogleMapPicker = function(mapId, lat, lng) {
                const box = document.getElementById(mapId + '_embed_box');
                const iframe = document.getElementById(mapId + '_iframe');
                if (box && iframe && lat && lng) {
                    iframe.src = 'https://maps.google.com/maps?q=' + encodeURIComponent(lat + ',' + lng) + '&z=15&output=embed';
                    box.style.display = 'block';
                }
            };
        </script>
    @endif
@endonce

@if(!empty($gmapsKey))
    <script>
        (function() {
            const setup = function() {
                const mapEl = document.getElementById('{{ $mapId }}');
                if (!mapEl || window._gmapPickers['{{ $mapId }}']) return;

                const latInput = document.getElementById('{{ $latInputId }}');
                const lngInput = document.getElementById('{{ $lngInputId }}');
                const addrInput = @json($addressInputId) ? document.getElementById(@json($addressInputId)) : null;

                const startLat = parseFloat(latInput && latInput.value ? latInput.value : {{ $defaultLat }});
                const startLng = parseFloat(lngInput && lngInput.value ? lngInput.value : {{ $defaultLng }});
                const center = { lat: startLat, lng: startLng };

                const map = new google.maps.Map(mapEl, { center: center, zoom: 14 });
                const marker = new google.maps.Marker({ position: center, map: map, draggable: true });
                const geocoder = new google.maps.Geocoder();

                function syncCoords(latLng) {
                    const lat = latLng.lat().toFixed(7);
                    const lng = latLng.lng().toFixed(7);
                    if (latInput) latInput.value = lat;
                    if (lngInput) lngInput.value = lng;
                    if (addrInput) {
                        geocoder.geocode({ location: latLng }, function(results, status) {
                            if (status === 'OK' && results[0]) {
                                addrInput.value = results[0].formatted_address;
                            }
                        });
                    }
                }

                map.addListener('click', function(e) {
                    marker.setPosition(e.latLng);
                    syncCoords(e.latLng);
                });

                marker.addListener('dragend', function(e) {
                    syncCoords(e.latLng);
                });

                if (addrInput && google.maps.places) {
                    const autocomplete = new google.maps.places.Autocomplete(addrInput);
                    autocomplete.addListener('place_changed', function() {
                        const place = autocomplete.getPlace();
                        if (place.geometry && place.geometry.location) {
                            map.setCenter(place.geometry.location);
                            map.setZoom(15);
                            marker.setPosition(place.geometry.location);
                            if (latInput) latInput.value = place.geometry.location.lat().toFixed(7);
                            if (lngInput) lngInput.value = place.geometry.location.lng().toFixed(7);
                        }
                    });
                }

                window._gmapPickers['{{ $mapId }}'] = { map: map, marker: marker };
            };

            if (window._gmapLoaded) {
                setup();
            } else {
                window._gmapQueue = window._gmapQueue || [];
                window._gmapQueue.push(setup);
            }
        })();
    </script>
@endif
