<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description"
      content="Sistema Prestamo | Huacachin">
<meta name="keywords"
      content="Huacachin | Prestamo |">
<meta name="author" content="la-themes">
{{-- asset(): la ruta relativa ../assets fallaba (404) en las rutas anidadas (/clients/173/edit). --}}
<link rel="icon" href="{{ asset('assets/images/logo/logo.png') }}" type="image/png">
<link rel="shortcut icon" href="{{ asset('assets/images/logo/logo.png') }}" type="image/png">
<title>@yield('title', 'Sistema') | Préstamos | Huacachin</title>

<!-- TODO: Cambiar de datepicker y dejar de usar jquery -->
@stack('datepicker_css')

@stack('styles')



