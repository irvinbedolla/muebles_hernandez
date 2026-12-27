<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Muebles Hernandez')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
<style>
        :root {
            --sidebar-width: 250px;
            --bg-navy: #11322E;         /* Verde bosque del logo */
            --brand-wood: #8E5B32;      /* Café madera del logo */
            --brand-wood-dark: #744825;
            --brand-cream: #F7F3E8;     /* Crema cálido del logo */
            --bs-primary: #11322E;
            --bs-primary-rgb: 17, 50, 46;
        }
        body {
            background-color: #F6F4EE;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }

        /* Adaptación global de clases Bootstrap Primary a la paleta del logo */
        .btn-primary {
            background-color: var(--bg-navy) !important;
            border-color: var(--bg-navy) !important;
        }
        .btn-primary:hover, .btn-primary:focus {
            background-color: #0B221F !important;
            border-color: #0B221F !important;
        }
        .btn-outline-primary {
            color: var(--bg-navy) !important;
            border-color: var(--bg-navy) !important;
        }
        .btn-outline-primary:hover {
            background-color: var(--bg-navy) !important;
            color: #fff !important;
        }
        .text-primary {
            color: var(--bg-navy) !important;
        }
        .bg-primary {
            background-color: var(--bg-navy) !important;
        }
        .text-accent-wood {
            color: var(--brand-wood) !important;
        }

        /* Estilos del Sidebar */
        #sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background-color: var(--bg-navy);
            color: white;
            transition: all 0.3s ease-in-out;
            z-index: 1050;
        }

        #sidebar .nav-link {
            color: rgba(247, 243, 232, 0.8);
            padding: 12px 20px;
            font-weight: 500;
            border-radius: 8px;
            margin: 2px 10px;
            transition: all 0.2s ease;
        }
        #sidebar .nav-link:hover {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.08);
        }
        #sidebar .nav-link.active {
            color: #ffffff !important;
            background-color: var(--brand-wood) !important;
            font-weight: 600;
        }

        /* Contenido Principal con Margen Dinámico */
        #content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            transition: all 0.3s ease-in-out;
        }

        /* ESTADO OCULTO EN PC */
        body.sidebar-collapsed #sidebar {
            margin-left: calc(-1 * var(--sidebar-width)) !important;
        }
        body.sidebar-collapsed #content {
            margin-left: 0 !important;
        }

        /* OVERLAY MÓVIL OSCURO */
        #sidebar_overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(17, 50, 46, 0.55);
            z-index: 1040;
            backdrop-filter: blur(2px);
        }

        .top-navbar {
            background-color: #ffffff;
            border-bottom: 2px solid rgba(142, 91, 50, 0.25);
        }
        .user-dropdown-btn {
            cursor: pointer;
            background-color: var(--brand-cream) !important;
            color: var(--bg-navy) !important;
            border: 1px solid rgba(142, 91, 50, 0.3);
            transition: background-color 0.2s;
        }
        .user-dropdown-btn:hover {
            background-color: rgba(142, 91, 50, 0.18) !important;
        }

        @media (max-width: 768px) {
            #sidebar {
                left: calc(-1 * var(--sidebar-width));
            }
            #content {
                margin-left: 0 !important;
            }
            body.show-mobile-sidebar #sidebar {
                left: 0 !important;
                box-shadow: 5px 0 15px rgba(0, 0, 0, 0.4);
            }
            body.show-mobile-sidebar #sidebar_overlay {
                display: block !important;
            }
        }
        #sidebar::-webkit-scrollbar {
            width: 6px;
        }
        #sidebar::-webkit-scrollbar-track {
            background: var(--bg-navy);
        }
        #sidebar::-webkit-scrollbar-thumb {
            background: rgba(142, 91, 50, 0.6);
            border-radius: 10px;
        }
        #sidebar::-webkit-scrollbar-thumb:hover {
            background: var(--brand-wood);
        }
        .bg-primary:not(.bg-opacity-10):not(.bg-opacity-25) {
            background-color: var(--bg-navy) !important;
        }
        .bg-primary.bg-opacity-10 {
            background-color: rgba(17, 50, 46, 0.12) !important;
        }
    </style>
</head>
<body>

    @if(session()->has('impersonate_original_id'))
        <div class="bg-dark text-white py-2 px-3 shadow-sm border-bottom border-warning" style="position: sticky; top: 0; z-index: 9999;">
            <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small">
                    <i class="bi bi-eye-fill text-warning me-1"></i>
                    Estás navegando en modo vista previa como:
                    <strong class="text-warning text-uppercase">{{ auth()->user()->username ?? auth()->user()->name }}</strong>
                </div>

                <form action="{{ route('impersonate.leave') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-warning btn-sm fw-bold text-dark rounded-3 px-3">
                        <i class="bi bi-box-arrow-left me-1"></i> Regresar a mi cuenta Admin
                    </button>
                </form>
            </div>
        </div>
    @endif

    <!-- OVERLAY OSCURO PARA CERRAR EL MENÚ EN MÓVILES AL HACER TAP FUERA -->
    <div id="sidebar_overlay" onclick="toggleSidebar()"></div>

    <!-- OVERLAY DE CARGA GLOBAL -->
    <div id="global_loader_overlay" class="position-fixed top-0 start-0 w-100 h-100 d-none justify-content-center align-items-center flex-column bg-dark bg-opacity-50" style="z-index: 99999; backdrop-filter: blur(3px);">
        <div class="card border-0 shadow-lg p-4 rounded-4 text-center bg-white align-items-center" style="max-width: 320px;">
            <div class="spinner-border text-primary mb-3" style="width: 3.5rem; height: 3.5rem;" role="status">
                <span class="visually-hidden">Procesando...</span>
            </div>
            <h6 class="fw-bold text-dark mb-1" id="loader_titulo">Procesando solicitud...</h6>
            <p class="text-muted small m-0" id="loader_subtitulo">Por favor espera un momento.</p>
        </div>
    </div>

    <!-- INCLUIR TU SIDEBAR ACTUAL -->
    @include('layouts.sidebar')

    <!-- CONTENT RIGHT -->
    <div id="content">
        <header class="top-navbar px-3 py-2 py-md-3 d-flex justify-content-between align-items-center shadow-sm">
            
            <div class="d-flex align-items-center gap-2">
                <!-- BOTÓN HAMBURGUESA PARA OCULTAR/MOSTRAR SIDEBAR EN PC Y MÓVIL -->
                <button type="button" class="btn btn-light border rounded-3 p-1 px-2 shadow-sm" onclick="toggleSidebar()" title="Ocultar / Mostrar Menú">
                    <i class="bi bi-list fs-4 text-dark"></i>
                </button>
                <h6 class="m-0 text-muted fw-semibold d-none d-sm-block">Sistema de Control Integral</h6>
            </div>

            <div class="d-flex align-items-center gap-2 gap-md-3">
                <!-- DROPDOWN EN EL NOMBRE DE USUARIO -->
                <div class="dropdown">
                    <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill user-dropdown-btn dropdown-toggle" 
                          id="userMenuDropdown" 
                          data-bs-toggle="dropdown" 
                          aria-expanded="false">
                        <i class="bi bi-person-circle me-1"></i> {{ auth()->user()->name ?? auth()->user()->username }}
                    </span>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 mt-2" aria-labelledby="userMenuDropdown">
                        <li class="px-3 py-2 border-bottom">
                            <span class="d-block text-dark fw-bold small">{{ auth()->user()->email }}</span>
                            <small class="text-muted extra-small">Sesión activa</small>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-2 text-dark" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                                <i class="bi bi-key me-2 text-primary"></i> Cambiar Contraseña
                            </button>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="dropdown-item py-2 text-danger fw-semibold">
                                    <i class="bi bi-box-arrow-left me-2"></i> Cerrar Sesión
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>

                <span class="small text-muted fw-bold"><i class="bi bi-calendar3 me-1"></i> {{ date('d-m-Y') }}</span>
            </div>
        </header>

        <main class="p-3 p-md-4">
            <!-- MENSAJES DE NOTIFICACIÓN GLOBAL -->
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm mb-3" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($errors->has('current_password') || $errors->has('new_password'))
                <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Ocurrió un error al intentar cambiar la contraseña. Por favor verifica los campos.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <!-- MODAL DE CAMBIO DE CONTRASEÑA -->
    <div class="modal fade" id="changePasswordModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title fw-bold text-dark">
                        <i class="bi bi-shield-lock text-primary me-2"></i>Cambiar Contraseña
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ route('profile.password') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-body py-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-muted">Contraseña Actual</label>
                            <input type="password" name="current_password" class="form-control rounded-3" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-muted">Nueva Contraseña</label>
                            <input type="password" name="new_password" class="form-control rounded-3" required minlength="6">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-muted">Confirmar Nueva Contraseña</label>
                            <input type="password" name="new_password_confirmation" class="form-control rounded-3" required minlength="6">
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-pill btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary rounded-pill btn-sm px-3 fw-bold">Actualizar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL VER IMAGEN DEL ARTÍCULO (BAJO DEMANDA) -->
    <div class="modal fade" id="modalVerFotoArticulo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title fw-bold text-dark text-truncate" id="titulo_foto_articulo">Foto del Artículo</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body text-center p-3">
                    <!-- Spinner mientras descarga la imagen -->
                    <div id="spinner_foto_articulo" class="py-5 d-none">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="small text-muted mt-2 mb-0">Cargando imagen...</p>
                    </div>

                    <!-- La imagen empieza sin src para no consumir datos al abrir la página -->
                    <img id="img_modal_articulo" src="" alt="Foto del artículo" class="img-fluid rounded-3 shadow-sm d-none" style="max-height: 70vh;">

                    <!-- Mensaje si no carga -->
                    <div id="error_foto_articulo" class="alert alert-warning small rounded-3 d-none mb-0">
                        <i class="bi bi-exclamation-triangle me-1"></i> No se pudo cargar la imagen.
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-3 px-4 fw-bold" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // FUNCIÓN UNIFICADA PARA OCULTAR / MOSTRAR SIDEBAR EN PC Y MÓVIL
        function toggleSidebar() {
            const isMobile = window.innerWidth <= 768;
            if (isMobile) {
                document.body.classList.toggle('show-mobile-sidebar');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
            }
        }

        // Funciones del Loader
        function mostrarCargando(titulo = 'Procesando solicitud...', subtitulo = 'Por favor espera un momento.') {
            document.getElementById('loader_titulo').innerText = titulo;
            document.getElementById('loader_subtitulo').innerText = subtitulo;
            const loader = document.getElementById('global_loader_overlay');
            loader.classList.remove('d-none');
            loader.classList.add('d-flex');
        }

        function ocultarCargando() {
            const loader = document.getElementById('global_loader_overlay');
            loader.classList.remove('d-flex');
            loader.classList.add('d-none');
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', function (e) {
                    if (e.defaultPrevented) return; // Respeta confirm() cancelados o validaciones JS
                    const btnSubmit = form.querySelector('button[type="submit"]');
                    if (btnSubmit) btnSubmit.disabled = true;
                    mostrarCargando('Guardando cambios...', 'No cierre ni recargue la página.');
                });
            });
        });

        window.verFotoArticulo = function(urlImagen, nombreArticulo) {
            const modalEl  = document.getElementById('modalVerFotoArticulo');
            const titulo   = document.getElementById('titulo_foto_articulo');
            const img      = document.getElementById('img_modal_articulo');
            const spinner  = document.getElementById('spinner_foto_articulo');
            const errBox   = document.getElementById('error_foto_articulo');

            titulo.innerText = nombreArticulo || 'Foto del Artículo';
            img.classList.add('d-none');
            errBox.classList.add('d-none');
            spinner.classList.remove('d-none');

            // Al asignar src recién se descarga la imagen
            img.onload = function() {
                spinner.classList.add('d-none');
                img.classList.remove('d-none');
            };
            img.onerror = function() {
                spinner.classList.add('d-none');
                errBox.classList.remove('d-none');
            };
            img.src = urlImagen;

            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
        };

        // Limpia el src al cerrar el modal para liberar memoria en el celular
        document.addEventListener('DOMContentLoaded', function() {
            const modalEl = document.getElementById('modalVerFotoArticulo');
            if (modalEl) {
                modalEl.addEventListener('hidden.bs.modal', function() {
                    document.getElementById('img_modal_articulo').src = '';
                });
            }
        });
    </script>
</body>
</html>