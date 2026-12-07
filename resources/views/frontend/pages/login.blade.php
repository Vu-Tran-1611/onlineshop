<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('frontend/login/style.css') }}">
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap"
        rel="stylesheet">
    <title>Login & Sign up Form</title>
</head>

<body>
    <div class="container {{ $action == 'register' ? 'active' : '' }}" id="container" style="min-height: 600px">

        <div class="form-container sign-up ">

            <form method="POST" action="{{ route('register') }}">
                @csrf
                <a href="/" style="display:flex; align-items:center; gap:5px;  font-size:1.5rem; color:rgb(46, 98, 193); text-decoration:none;">
                    <span style="display:inline-flex; align-items:center; justify-content:center; width:40px; height:40px; border-radius:50%; background-color:#264375; flex-shrink:0;">
                        <svg style="width:26px; height:26px;" fill="none" stroke="#ffffff" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0h6"></path>
                        </svg>
                    </span>
                    <span style="font-size:1.5rem; color:rgb(46, 98, 193);font-weight:bold">{{ env('APP_NAME', 'VuShop') }}</span>
                </a>

                <h1>Create Account</h1>

                {{-- <div class="social-icons">
                    <a href="#" class="icon"><i class="fa-brands fa-google-plus-g"></i></a>
                    <a href="#" class="icon"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="#" class="icon"><i class="fa-brands fa-linkedin-in"></i></a>
                </div>
                <span>or use your email for registeration</span> --}}
                <input name="name" type="text" placeholder="Username">
                <input name="email" type="email" placeholder="Email">
                <input name="password" type="password" placeholder="Password">
                <input name="password_confirmation" type="password" placeholder="Password">
                <div class="error-show">
                    @if ($errors->any())
                        @foreach ($errors->all() as $err)
                            <h4 class="error_alert">{{ $err }}</h4>
                        @endforeach
                    @endif
                </div>
                <button>Sign Up</button>
            </form>
        </div>
        <div class="form-container sign-in">
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <a href="/" style="display:flex; align-items:center; gap:5px;  font-size:1.5rem; color:rgb(46, 98, 193); text-decoration:none;">
                    <span style="display:inline-flex; align-items:center; justify-content:center; width:40px; height:40px; border-radius:50%; background-color:#264375; flex-shrink:0;">
                        <svg style="width:26px; height:26px;" fill="none" stroke="#ffffff" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0h6"></path>
                        </svg>
                    </span>
                    <span style="font-size:1.5rem; color:rgb(46, 98, 193);font-weight:bold">{{ env('APP_NAME', 'VuShop') }}</span>
                </a>
                <h1>Log In</h1>
                {{-- <div class="social-icons">
                    <a href="#" class="icon"><i class="fa-brands fa-google-plus-g"></i></a>
                    <a href="#" class="icon"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="#" class="icon"><i class="fa-brands fa-linkedin-in"></i></a>
                </div>
                <span>or use your email password</span> --}}
                <input name="email" type="email" placeholder="Email">
                <input name="password" type="password" placeholder="Password">
                <div class="error-show">
                    @if ($errors->any())
                        @foreach ($errors->all() as $err)
                            <h4 class="error_alert">{{ $err }}</h4>
                        @endforeach
                    @endif
                </div>
                <a href="/forgot-password">Forget Your Password?</a>
                <button>Log In</button>
            </form>
        </div>
        <div class="toggle-container">
            <div class="toggle">
                <div class="toggle-panel toggle-left">
                    <h1>Welcome Back!</h1>
                    <p>Enter your personal details to use all of site features</p>
                    <button class="hidden toggle-button" id="login">Log In</button>
                </div>
                <div class="toggle-panel toggle-right">
                    <h1>Hi! New Customer?</h1>
                    <p>Register with your personal details to use all of site features</p>
                    <button class="hidden toggle-button" id="register">Sign Up</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Jquery UI --}}
    <script src="https://code.jquery.com/jquery-3.6.0.js"></script>
    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"></script>
    <script src="{{ asset('frontend/login/script.js') }}"></script>
    <script>
        $(document).ready(function() {
            $(".toggle-button").on("click", function() {
                id = $(this).attr('id');
                console.log(id)
                $(".error-show").remove()
                history.replaceState({}, '', id);
            });

            // Fill the log-in form when a demo code (e.g. "b0") is typed in the email field
            const demoLogins = @json(collect(config('chat_demo.logins', []))->filter(fn ($login) => $login['email'] && $login['password']));
            $('.sign-in input[name="email"]').on('input', function() {
                const login = demoLogins[this.value.trim().toLowerCase()];
                if (login) {
                    this.value = login.email;
                    $('.sign-in input[name="password"]').val(login.password);
                }
            });
        });
    </script>
</body>

</html>
