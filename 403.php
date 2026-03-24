<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>403 — Accès refusé</title>
    <style>
        :root {
            --bg1: #0f172a;
            --bg2: #0b2545;
            --card: #0b1220d9;
            --accent: #ff6b6b;
            --muted: #cbd5e1;
            --glass: rgba(255, 255, 255, 0.04);
        }

        * {
            box-sizing: border-box
        }

        html,
        body {
            height: 100%
        }

        body {
            margin: 0;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial;
            background: radial-gradient(600px 400px at 10% 10%, rgba(255, 107, 107, 0.06), transparent 10%),
                linear-gradient(180deg, var(--bg1), var(--bg2));
            color: #e6eef8;
            -webkit-font-smoothing: antialiased;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px;
            gap: 24px;
        }

        .card {
            width: min(980px, 100%);
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.02), rgba(255, 255, 255, 0.01));
            border-radius: 14px;
            display: flex;
            align-items: center;
            gap: 28px;
            padding: 28px;
            box-shadow: 0 10px 30px rgba(2, 6, 23, 0.6);
            border: 1px solid rgba(255, 255, 255, 0.03);
            backdrop-filter: blur(6px);
        }

        .art {
            flex: 0 0 220px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(255, 107, 107, 0.12), rgba(99, 102, 241, 0.08));
            border-radius: 10px;
            padding: 22px;
        }

        .art svg {
            width: 140px;
            height: 140px;
            display: block
        }

        .content {
            flex: 1 1 auto;
            min-width: 0;
        }

        h1 {
            margin: 0;
            font-size: 48px;
            letter-spacing: -1px;
            display: flex;
            align-items: baseline;
            gap: 12px;
        }

        .code {
            font-weight: 800;
            font-size: 72px;
            color: var(--accent);
            line-height: 0.9;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial;
            text-shadow: 0 6px 24px rgba(255, 107, 107, 0.14);
        }

        p.lead {
            margin: 12px 0 18px 0;
            color: var(--muted);
            font-size: 16px;
            line-height: 1.5;
        }

        .actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .btn {
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: transform .12s ease, box-shadow .12s ease;
            border: 1px solid rgba(255, 255, 255, 0.04);
            background: var(--glass);
            color: inherit;
        }

        .btn.primary {
            background: linear-gradient(90deg, #ff7a7a, #ff6b6b);
            color: #081025;
            box-shadow: 0 8px 26px rgba(255, 107, 107, 0.14);
        }

        .btn:hover {
            transform: translateY(-3px)
        }

        .btn.ghost {
            background: transparent;
            border: 1px solid rgba(255, 255, 255, 0.06);
            color: var(--muted)
        }

        .hint {
            font-size: 13px;
            color: rgba(255, 255, 255, 0.25);
            margin-top: 14px
        }

        @media (max-width:720px) {
            .card {
                flex-direction: column;
                align-items: stretch;
                padding: 20px
            }

            .art {
                flex: 0 0 auto;
                width: 100%;
                padding: 18px
            }

            h1 {
                font-size: 28px
            }

            .code {
                font-size: 48px
            }
        }
    </style>
</head>

<body>
    <div class="card" role="region" aria-labelledby="titre403">
        <div class="art" aria-hidden="true">
            <!-- simple illustrative SVG padlock / shield -->
            <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                    <linearGradient id="g" x1="0" x2="1">
                        <stop offset="0" stop-color="#ff9b9b" />
                        <stop offset="1" stop-color="#ff6b6b" />
                    </linearGradient>
                </defs>
                <rect x="6" y="18" width="52" height="36" rx="6" fill="url(#g)" opacity="0.12" />
                <path d="M20 26v-4a12 12 0 1 1 24 0v4" stroke="#ffd6d6" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" />
                <rect x="12" y="26" width="40" height="24" rx="4" fill="#0b1220" />
                <path d="M32 34a3.8 3.8 0 1 0 0 7.6A3.8 3.8 0 0 0 32 34z" fill="#ffded6" />
                <path d="M32 35.5v1.8" stroke="#0b1220" stroke-width="1.6" stroke-linecap="round" />
            </svg>
        </div>

        <div class="content">
            <h1 id="titre403"><span class="code">403</span> Accès refusé</h1>
            <p class="lead">Vous n'avez pas la permission d'accéder à cette ressource ou cette action est interdite.</p>
            <div class="actions">
                <a class="btn" href="javascript:history.back()" title="Retour"> Revenir en arrière</a>
            </div>
            <div class="hint">Si vous pensez que c'est une erreur, contactez l'administrateur avec l'URL et l'heure de l'accès.</div>
        </div>
    </div>
</body>

</html>