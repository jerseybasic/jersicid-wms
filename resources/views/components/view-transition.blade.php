{{-- Pindah halaman tanpa kedip putih (View Transitions antar-halaman, Chrome/Edge 126+).
     Harus inline dan paling awal di <head>: bila aturan ini hanya ada di file CSS, Chrome sering
     membatalkan transisi ("opt-in disabled") pada halaman yang besar. Gaya transisinya (durasi, sidebar &
     header diam) ada di resources/css/app.css. Mati saat "kurangi gerakan"; browser lama mengabaikannya. --}}
<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
