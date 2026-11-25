<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mueblería Hernández - Iniciar Sesión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --brand-green: #11322E;
            --brand-green-hover: #0B221F;
            --brand-wood: #8E5B32;
            --brand-cream: #F7F3E8;
        }
        body {
            background: linear-gradient(135deg, #EFE9DA 0%, #F7F3E8 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .login-card {
            max-width: 430px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 12px 35px rgba(17, 50, 46, 0.14);
            border: 1px solid rgba(142, 91, 50, 0.2);
        }
        .login-header {
            background-color: var(--brand-cream);
            color: var(--brand-green);
            padding: 28px 24px 20px;
            text-align: center;
            border-bottom: 3px solid var(--brand-wood);
        }
        .login-logo {
            max-width: 240px;
            height: auto;
            margin-bottom: 8px;
        }
        .form-control:focus {
            border-color: var(--brand-wood);
            box-shadow: 0 0 0 0.2rem rgba(142, 91, 50, 0.2);
        }
        .btn-custom {
            background-color: var(--brand-green);
            color: #ffffff;
            font-weight: 600;
            padding: 12px;
            border-radius: 10px;
            border: none;
            transition: all 0.2s ease;
        }
        .btn-custom:hover {
            background-color: var(--brand-green-hover);
            color: #ffffff;
            transform: translateY(-1px);
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100">

    <div class="card login-card w-100 m-3">
        <div class="login-header">
            <img src="{{ asset('images/logo-muebleria.jpg') }}" alt="Mueblería Hernández" class="login-logo">
            <small class="d-block fw-semibold mt-1" style="color: var(--brand-wood); letter-spacing: 0.5px;">
                Sistema de Control Integral
            </small>
        </div>
        <div class="card-body p-4 bg-white">
            
            @if ($errors->any())
                <div class="alert alert-danger small rounded-3 py-2">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label small fw-semibold" style="color: var(--brand-green);">Correo Electrónico</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="color: var(--brand-wood);"><i class="bi bi-envelope"></i></span>
                        <input type="email" name="email" class="form-control bg-light border-start-0 ps-0" placeholder="usuario@muebleria-hernandez.com" value="{{ old('email') }}" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold" style="color: var(--brand-green);">Contraseña</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="color: var(--brand-wood);"><i class="bi bi-lock"></i></span>
                        <input type="password" name="password" class="form-control bg-light border-start-0 ps-0" placeholder="••••••••" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-custom w-100 shadow-sm">
                    <i class="bi bi-box-arrow-in-right me-2"></i> Iniciar Sesión
                </button>
            </form>
        </div>
    </div>

</body>
</html>