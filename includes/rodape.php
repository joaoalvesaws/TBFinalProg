</main>

<footer class="container pb-4 pt-3 mt-auto rodape-kosmos">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 pt-3 border-top border-light border-opacity-10 small">
        <span class="texto-sombra-fundo">
            &copy; <?= date('Y') ?> <strong>Kosmos</strong> · Gestão de Escalas
        </span>

        <a href="/privacidade.php" class="link-rodape-kosmos texto-sombra-fundo">
            Privacidade e proteção de dados
        </a>
    </div>
</footer>

<style>
    .rodape-kosmos {
        position: relative;
        z-index: 1;
        color: rgba(255, 255, 255, 0.72);
    }

    .link-rodape-kosmos {
        color: rgba(255, 255, 255, 0.85);
        text-decoration: none;
        transition: color 0.15s ease;
    }

    .link-rodape-kosmos:hover {
        color: #ffffff;
        text-decoration: underline;
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="/assets/app.js" defer></script>

<script>
window.addEventListener('DOMContentLoaded', () => {
    fetch('/cron_avisos.php?key=Kosmos2026@')
        .then(res => res.text())
        .then(data => console.log('Fila de e-mails processada:', data))
        .catch(err => console.error('Erro ao acionar cron:', err));
});

// Guarda o evento de instalação do PWA sem interromper o usuário com popup
window.addEventListener('beforeinstallprompt', (e) => {
    window.kosmosInstallPrompt = e;
    console.log('PWA instalável disponível');
});

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/service-worker.js')
        .then(() => console.log('Service Worker registrado'))
        .catch(err => console.error(err));
}
</script>

</body>
</html>