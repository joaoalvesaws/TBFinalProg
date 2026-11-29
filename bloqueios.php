<?php
// src/bloqueios.php
// O voluntário informa os dias em que NÃO pode servir (férias, viagem, compromissos).
// LGPD: guarda só o período, nunca o motivo.
// O regras.php e o gerador de IA respeitam estes bloqueios ao escalar.
//
// Depende de: includes/sessao.php, includes/util.php (post, flash, redirecionar,
//   dataValida), includes/topo.php e includes/rodape.php.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

$usuario   = exigirLogin();
$usuarioId = (int) $usuario['id'];

const MAX_DIAS_BLOQUEIO     = 366;   // maior período de um único bloqueio ou recorrência
const MAX_BLOQUEIOS_ATIVOS  = 120;   // bloqueios atuais ou futuros por pessoa

$fmt = fn(string $data): string => date('d/m/Y', strtotime($data));

$diasSemanaCurtos = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
$diasSemanaPlurais = [
    0 => 'domingos',
    1 => 'segundas-feiras',
    2 => 'terças-feiras',
    3 => 'quartas-feiras',
    4 => 'quintas-feiras',
    5 => 'sextas-feiras',
    6 => 'sábados',
];

// ---------------------------------------------------------------
// Ações (todas por POST com token CSRF)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $acao = post('acao');

    // ---------- 1. Criar bloqueio por período ----------
    if ($acao === 'criar') {
        $inicio = post('data_inicio');
        $fim    = post('data_fim');
        $hoje   = date('Y-m-d');
        $erros  = [];

        if (!dataValida($inicio) || !dataValida($fim)) {
            $erros[] = 'Informe as datas de início e de fim.';
        } elseif ($fim < $hoje) {
            $erros[] = 'A data final não pode estar no passado.';
        } elseif ($fim < $inicio) {
            $erros[] = 'A data final não pode ser anterior à inicial.';
        } elseif ((new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($fim))->days > MAX_DIAS_BLOQUEIO) {
            $erros[] = 'Um bloqueio pode ter no máximo ' . MAX_DIAS_BLOQUEIO . ' dias.';
        }

        if (!$erros) {
            $s = $pdo->prepare('SELECT COUNT(*) FROM bloqueios WHERE usuario_id = ? AND data_fim >= CURDATE()');
            $s->execute([$usuarioId]);
            if ((int) $s->fetchColumn() >= MAX_BLOQUEIOS_ATIVOS) {
                $erros[] = 'Você atingiu o limite de ' . MAX_BLOQUEIOS_ATIVOS
                         . ' bloqueios. Remova os que não valem mais.';
            }

            // Já existe um bloqueio que cobre todo este período?
            $s = $pdo->prepare(
                'SELECT 1 FROM bloqueios
                  WHERE usuario_id = ? AND data_inicio <= ? AND data_fim >= ? LIMIT 1'
            );
            $s->execute([$usuarioId, $inicio, $fim]);
            if ($s->fetchColumn()) {
                $erros[] = 'Este período já está bloqueado.';
            }
        }

        if ($erros) {
            foreach ($erros as $mensagem) {
                flash('danger', $mensagem);
            }
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO bloqueios (usuario_id, data_inicio, data_fim) VALUES (?, ?, ?)'
                )->execute([$usuarioId, $inicio, $fim]);

                flash('success', 'Bloqueio salvo: de ' . $fmt($inicio) . ' a ' . $fmt($fim) . '.');

                // O bloqueio vale para escalas FUTURAS. Escalas já publicadas continuam.
                $s = $pdo->prepare(
                    "SELECT COUNT(*)
                       FROM escalas es
                       JOIN eventos ev ON ev.id = es.evento_id
                      WHERE es.usuario_id = ?
                        AND es.status IN ('ENVIADA', 'ACEITA')
                        AND ev.data BETWEEN ? AND ?
                        AND TIMESTAMP(ev.data, ev.hora_fim) >= NOW()"
                );
                $s->execute([$usuarioId, $inicio, $fim]);
                $jaEscalado = (int) $s->fetchColumn();

                if ($jaEscalado > 0) {
                    flash('warning', 'Atenção: você já está escalado(a) em ' . $jaEscalado
                        . ' evento(s) nesse período. O bloqueio não cancela escalas que já existem: '
                        . 'peça a troca em "Trocas".');
                }
            } catch (PDOException $ex) {
                error_log('Erro ao salvar bloqueio: ' . $ex->getMessage());
                flash('danger', 'Não foi possível salvar. Tente novamente.');
            }
        }

    // ---------- 2. Criar bloqueio recorrente por dia da semana ----------
    } elseif ($acao === 'criar_recorrente') {
        $diasRaw = $_POST['dias_semana'] ?? [];
        $diasSelecionados = [];
        if (is_array($diasRaw)) {
            foreach ($diasRaw as $d) {
                if (is_numeric($d)) {
                    $diaInt = (int) $d;
                    if ($diaInt >= 0 && $diaInt <= 6) {
                        $diasSelecionados[$diaInt] = $diaInt;
                    }
                }
            }
        }
        $diasSelecionados = array_values($diasSelecionados);

        $inicio = post('data_inicio_rec');
        $fim    = post('data_fim_rec');
        $hoje   = date('Y-m-d');
        $erros  = [];

        if (!$diasSelecionados) {
            $erros[] = 'Selecione pelo menos um dia da semana (ex.: Qua).';
        }

        if (!dataValida($inicio) || !dataValida($fim)) {
            $erros[] = 'Informe as datas inicial e final da recorrência.';
        } elseif ($inicio < $hoje) {
            $erros[] = 'A data inicial não pode estar no passado.';
        } elseif ($fim < $inicio) {
            $erros[] = 'A data final não pode ser anterior à inicial.';
        } elseif ((new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($fim))->days > MAX_DIAS_BLOQUEIO) {
            $erros[] = 'A recorrência pode abranger no máximo ' . MAX_DIAS_BLOQUEIO . ' dias.';
        }

        $datasNovas = [];
        $jaBloqueadas = 0;

        if (!$erros) {
            $cursor = new DateTimeImmutable($inicio);
            $limite = new DateTimeImmutable($fim);
            $datasCandidatas = [];

            while ($cursor <= $limite) {
                if (in_array((int) $cursor->format('w'), $diasSelecionados, true)) {
                    $datasCandidatas[] = $cursor->format('Y-m-d');
                }
                $cursor = $cursor->modify('+1 day');
            }

            if (!$datasCandidatas) {
                $erros[] = 'Nenhuma data correspondente ao dia da semana escolhido foi encontrada nesse período.';
            } else {
                $stmtExiste = $pdo->prepare(
                    'SELECT 1 FROM bloqueios
                      WHERE usuario_id = ? AND data_inicio <= ? AND data_fim >= ? LIMIT 1'
                );

                foreach ($datasCandidatas as $dataCand) {
                    $stmtExiste->execute([$usuarioId, $dataCand, $dataCand]);
                    if ($stmtExiste->fetchColumn()) {
                        $jaBloqueadas++;
                    } else {
                        $datasNovas[] = $dataCand;
                    }
                }

                if (!$datasNovas) {
                    $erros[] = 'Todas as datas desse dia da semana já estão bloqueadas no período informado.';
                } else {
                    $s = $pdo->prepare('SELECT COUNT(*) FROM bloqueios WHERE usuario_id = ? AND data_fim >= CURDATE()');
                    $s->execute([$usuarioId]);
                    $ativosAtuais = (int) $s->fetchColumn();

                    if ($ativosAtuais + count($datasNovas) > MAX_BLOQUEIOS_ATIVOS) {
                        $restantes = max(0, MAX_BLOQUEIOS_ATIVOS - $ativosAtuais);
                        $erros[] = 'Este bloqueio adicionaria ' . count($datasNovas) . ' datas, ultrapassando o limite de '
                                 . MAX_BLOQUEIOS_ATIVOS . ' bloqueios ativos (restam ' . $restantes . ' vagas). Reduza o período.';
                    }
                }
            }
        }

        if ($erros) {
            foreach ($erros as $mensagem) {
                flash('danger', $mensagem);
            }
        } else {
            try {
                $pdo->beginTransaction();
                $stmtIns = $pdo->prepare(
                    'INSERT INTO bloqueios (usuario_id, data_inicio, data_fim) VALUES (?, ?, ?)'
                );
                foreach ($datasNovas as $dataNova) {
                    $stmtIns->execute([$usuarioId, $dataNova, $dataNova]);
                }
                $pdo->commit();

                $nomesDias = array_map(fn(int $d): string => $diasSemanaPlurais[$d], $diasSelecionados);
                $resumoDias = implode(', ', $nomesDias);

                $msgSucesso = 'Bloqueio recorrente salvo: ' . count($datasNovas)
                            . (count($datasNovas) === 1 ? ' data bloqueada' : ' datas bloqueadas')
                            . ' (' . $resumoDias . ', de ' . $fmt($inicio) . ' a ' . $fmt($fim) . ').';
                if ($jaBloqueadas > 0) {
                    $msgSucesso .= ' (' . $jaBloqueadas . ' já estavam bloqueadas.)';
                }
                flash('success', $msgSucesso);

                // Verifica se já está escalado em alguma das datas bloqueadas
                $placeholders = implode(',', array_fill(0, count($datasNovas), '?'));
                $s = $pdo->prepare(
                    "SELECT COUNT(*)
                       FROM escalas es
                       JOIN eventos ev ON ev.id = es.evento_id
                      WHERE es.usuario_id = ?
                        AND es.status IN ('ENVIADA', 'ACEITA')
                        AND ev.data IN ($placeholders)
                        AND TIMESTAMP(ev.data, ev.hora_fim) >= NOW()"
                );
                $s->execute(array_merge([$usuarioId], $datasNovas));
                $jaEscalado = (int) $s->fetchColumn();

                if ($jaEscalado > 0) {
                    flash('warning', 'Atenção: você já está escalado(a) em ' . $jaEscalado
                        . ' evento(s) nessas datas. O bloqueio não cancela escalas que já existem: '
                        . 'peça a troca em "Trocas".');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Erro ao salvar bloqueio recorrente: ' . $ex->getMessage());
                flash('danger', 'Não foi possível salvar o bloqueio recorrente. Tente novamente.');
            }
        }

    // ---------- 3. Remover um bloqueio específico ----------
    } elseif ($acao === 'excluir') {
        $stmt = $pdo->prepare('DELETE FROM bloqueios WHERE id = ? AND usuario_id = ?');
        $stmt->execute([(int) post('id'), $usuarioId]);

        if ($stmt->rowCount() === 1) {
            flash('success', 'Bloqueio removido.');
        } else {
            flash('danger', 'Bloqueio não encontrado.');
        }

    // ---------- 4. Remover em lote todos os bloqueios de 1 dia de um dia da semana ----------
    } elseif ($acao === 'excluir_dia_semana') {
        $diaAlvo = (int) post('dia_semana');
        if ($diaAlvo >= 0 && $diaAlvo <= 6) {
            $s = $pdo->prepare(
                'SELECT id, data_inicio FROM bloqueios
                  WHERE usuario_id = ? AND data_fim >= CURDATE() AND data_inicio = data_fim'
            );
            $s->execute([$usuarioId]);
            $idsRemover = [];
            foreach ($s->fetchAll() as $row) {
                if ((int) (new DateTimeImmutable($row['data_inicio']))->format('w') === $diaAlvo) {
                    $idsRemover[] = (int) $row['id'];
                }
            }

            if ($idsRemover) {
                $placeholders = implode(',', array_fill(0, count($idsRemover), '?'));
                $del = $pdo->prepare("DELETE FROM bloqueios WHERE usuario_id = ? AND id IN ($placeholders)");
                $del->execute(array_merge([$usuarioId], $idsRemover));
                flash('success', count($idsRemover) . ' bloqueio(s) de ' . $diasSemanaPlurais[$diaAlvo] . ' removido(s).');
            }
        }
    }

    redirecionar('/bloqueios.php');
    exit;
}

// ---------------------------------------------------------------
// Dados da tela
// ---------------------------------------------------------------
$stmt = $pdo->prepare(
    'SELECT id, data_inicio, data_fim FROM bloqueios
      WHERE usuario_id = ? AND data_fim >= CURDATE()
      ORDER BY data_inicio'
);
$stmt->execute([$usuarioId]);
$ativos = $stmt->fetchAll();

// Conta bloqueios pontuais por dia da semana para oferecer remoção rápida em lote
$contagemPorDiaSemana = [];
foreach ($ativos as $b) {
    if ($b['data_inicio'] === $b['data_fim']) {
        $w = (int) (new DateTimeImmutable($b['data_inicio']))->format('w');
        $contagemPorDiaSemana[$w] = ($contagemPorDiaSemana[$w] ?? 0) + 1;
    }
}

$stmt = $pdo->prepare(
    'SELECT id, data_inicio, data_fim FROM bloqueios
      WHERE usuario_id = ? AND data_fim < CURDATE()
      ORDER BY data_fim DESC
      LIMIT 10'
);
$stmt->execute([$usuarioId]);
$passados = $stmt->fetchAll();

$hojeStr = date('Y-m-d');
$tresMesesStr = (new DateTimeImmutable($hojeStr))->modify('+3 months')->format('Y-m-d');

$tituloPagina = 'Meus bloqueios';
include __DIR__ . '/includes/topo.php';
?>

<style>
    /* Fundo estrelado fixo e rolagem fluida no desktop e Android */
    html, body {
        margin: 0;
        padding: 0;
        width: 100%;
        min-height: 100%;
        background-color: #090d16 !important;
        overflow-x: clip;
        touch-action: pan-y;
        -webkit-overflow-scrolling: touch;
    }

    .fundo-estrelado {
        position: fixed;
        top: -60px;
        left: 0;
        right: 0;
        bottom: -60px;
        z-index: 0;
        background-color: #090d16;
        background-image: linear-gradient(160deg, rgba(9, 13, 22, 0.58) 0%, rgba(13, 27, 48, 0.68) 100%), url('/img/fundoestrelado.jpg');
        background-position: center center;
        background-size: cover;
        background-repeat: no-repeat;
        pointer-events: none;
    }

    /* Destaque escuro translúcido para a barra de navegação superior */
    header, nav.navbar {
        position: relative;
        z-index: 1030;
        background: rgba(9, 13, 22, 0.85) !important;
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        border-bottom: 1px solid rgba(255, 255, 255, 0.14);
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.35);
    }

    nav.navbar .navbar-brand,
    nav.navbar .nav-link,
    nav.navbar .navbar-text,
    nav.navbar > .container a,
    nav.navbar > .container-fluid a {
        color: rgba(255, 255, 255, 0.92) !important;
    }

    nav.navbar .nav-link:hover,
    nav.navbar .nav-link.active {
        color: #ffffff !important;
    }

    nav.navbar .dropdown-menu .dropdown-item {
        color: #212529 !important;
    }

    nav.navbar .navbar-toggler {
        border-color: rgba(255, 255, 255, 0.35) !important;
    }

    nav.navbar .navbar-toggler-icon {
        filter: invert(1) brightness(1.6);
    }

    footer {
        position: relative;
        z-index: 1;
        background: transparent !important;
        color: rgba(255, 255, 255, 0.75) !important;
    }

    .conteudo-sobre-fundo {
        position: relative;
        z-index: 1;
    }

    .texto-sombra-fundo {
        text-shadow: 0 2px 12px rgba(0, 0, 0, 0.85);
    }

    .card-bloqueio {
        background: rgba(255, 255, 255, 0.98);
        box-shadow: 0 14px 34px rgba(0, 0, 0, 0.38);
    }

    .icone-topo-card {
        width: 42px;
        height: 42px;
    }

    /* Seletor de abas entre Período e Dia da semana */
    .seletor-modo-bloqueio {
        background-color: #f1f5f9;
        padding: 0.25rem;
        border-radius: 0.75rem;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.25rem;
    }
    .btn-modo-bloqueio {
        border: 0;
        background: transparent;
        color: #475569;
        font-size: 0.84rem;
        font-weight: 600;
        padding: 0.45rem 0.75rem;
        border-radius: 0.55rem;
        transition: all 0.15s ease;
    }
    .btn-modo-bloqueio.ativo {
        background-color: #ffffff;
        color: #0d6efd;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
    }

    /* Botões de atalho rápido */
    .atalhos-datas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .btn-atalho-data {
        font-size: 0.78rem;
        font-weight: 500;
        padding: 0.32rem 0.65rem;
        border-radius: 999px;
        border: 1px solid #cbd5e1;
        background-color: #f8fafc;
        color: #334155;
        transition: all 0.15s ease;
    }
    .btn-atalho-data:hover {
        background-color: #e2e8f0;
        color: #0f172a;
    }
    .btn-atalho-data.ativo {
        background-color: #0d6efd;
        border-color: #0d6efd;
        color: #ffffff;
    }

    /* Pílulas de seleção dos dias da semana */
    .grade-dias-semana {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 0.35rem;
    }
    .pill-dia-semana {
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 0.5rem 0.2rem;
        border-radius: 0.6rem;
        border: 1px solid #cbd5e1;
        background-color: #f8fafc;
        color: #334155;
        cursor: pointer;
        user-select: none;
        transition: all 0.15s ease;
    }
    .pill-dia-semana:hover {
        background-color: #e2e8f0;
    }
    .btn-check:checked + .pill-dia-semana {
        background-color: #0d6efd;
        border-color: #0d6efd;
        color: #ffffff;
        box-shadow: 0 2px 6px rgba(13, 110, 253, 0.28);
    }

    .campo-data {
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .campo-data:focus {
        border-color: #0d6efd !important;
        box-shadow: 0 0 0 0.22rem rgba(13, 110, 253, 0.18) !important;
    }

    .item-bloqueio {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .item-bloqueio:hover {
        background-color: #ffffff;
        border-color: #cbd5e1;
    }
</style>

<!-- Fundo estrelado fixo -->
<div class="fundo-estrelado" aria-hidden="true"></div>

<div class="conteudo-sobre-fundo pb-4">
    <!-- Cabeçalho da página (sem o botão Minhas escalas) -->
    <div class="mb-4">
        <h1 class="h3 fw-bold text-white mb-1 texto-sombra-fundo">Meus bloqueios</h1>
        <p class="text-light small mb-0 texto-sombra-fundo">
            Informe os períodos ou dias da semana em que você não estará disponível para servir.
        </p>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Coluna Esquerda: Formulário de Novo Bloqueio -->
        <div class="col-12 col-lg-5">
            <div class="card border-0 rounded-4 card-bloqueio">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary flex-shrink-0 icone-topo-card">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/>
                                <path d="M6.146 7.146a.5.5 0 0 1 .708 0L8 8.293l1.146-1.147a.5.5 0 1 1 .708.708L8.707 9l1.147 1.146a.5.5 0 0 1-.708.708L8 9.707l-1.146 1.147a.5.5 0 0 1-.708-.708L7.293 9 6.146 7.854a.5.5 0 0 1 0-.708"/>
                            </svg>
                        </div>
                        <div>
                            <h2 class="h5 fw-bold text-dark mb-0">Bloquear dias</h2>
                            <span class="text-secondary small">Período ou dia fixo da semana</span>
                        </div>
                    </div>

                    <p class="small text-secondary mb-3">
                        Marque os dias em que você <strong>não pode</strong> servir. Em respeito à
                        <strong>LGPD</strong>, o sistema guarda apenas as datas — nunca o motivo.
                    </p>

                    <!-- Alternador: Período x Dia da semana -->
                    <div class="seletor-modo-bloqueio mb-3" role="tablist">
                        <button type="button" class="btn-modo-bloqueio ativo" data-modo-alvo="painel-periodo" aria-selected="true">
                            Período específico
                        </button>
                        <button type="button" class="btn-modo-bloqueio" data-modo-alvo="painel-recorrente" aria-selected="false">
                            Dia da semana
                        </button>
                    </div>

                    <!-- MODO 1: Período específico -->
                    <div id="painel-periodo">
                        <div class="mb-3">
                            <div class="text-uppercase text-secondary fw-semibold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                                Atalhos rápidos
                            </div>
                            <div class="atalhos-datas">
                                <button type="button" class="btn btn-atalho-data" data-atalho-periodo="hoje">Hoje</button>
                                <button type="button" class="btn btn-atalho-data" data-atalho-periodo="fim-semana">Este fim de semana</button>
                                <button type="button" class="btn btn-atalho-data" data-atalho-periodo="proximo-domingo">Próximo domingo</button>
                                <button type="button" class="btn btn-atalho-data" data-atalho-periodo="sete-dias">Próximos 7 dias</button>
                            </div>
                        </div>

                        <form method="POST" data-intervalo-datas>
                            <?= csrfCampo() ?>
                            <input type="hidden" name="acao" value="criar">

                            <div class="row g-2 mb-3">
                                <div class="col-12 col-sm-6">
                                    <label for="data_inicio" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                        De
                                    </label>
                                    <input
                                        type="date"
                                        class="form-control form-control-lg bg-white text-dark border border-secondary-subtle rounded-3 fs-6 campo-data"
                                        id="data_inicio"
                                        name="data_inicio"
                                        min="<?= e($hojeStr) ?>"
                                        required
                                    >
                                </div>

                                <div class="col-12 col-sm-6">
                                    <label for="data_fim" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                        Até
                                    </label>
                                    <input
                                        type="date"
                                        class="form-control form-control-lg bg-white text-dark border border-secondary-subtle rounded-3 fs-6 campo-data"
                                        id="data_fim"
                                        name="data_fim"
                                        min="<?= e($hojeStr) ?>"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="form-text m-0">Para um dia só, repita a mesma data.</span>
                                <span id="badge-contagem-dias" class="badge bg-primary-subtle text-primary rounded-pill d-none"></span>
                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary btn-lg w-100 rounded-3 fw-semibold fs-6 py-2"
                                data-enviando="Salvando..."
                            >
                                Salvar bloqueio
                            </button>
                        </form>
                    </div>

                    <!-- MODO 2: Recorrente por dia da semana (ex.: Todas as quartas) -->
                    <div id="painel-recorrente" class="d-none">
                        <form method="POST">
                            <?= csrfCampo() ?>
                            <input type="hidden" name="acao" value="criar_recorrente">

                            <div class="mb-3">
                                <label class="form-label text-uppercase text-secondary fw-semibold d-block mb-1" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                    Repetir toda semana em
                                </label>
                                <div class="grade-dias-semana">
                                    <?php foreach ($diasSemanaCurtos as $indiceDia => $nomeCurto): ?>
                                        <div>
                                            <input
                                                type="checkbox"
                                                class="btn-check chk-dia-semana"
                                                name="dias_semana[]"
                                                id="dia-sem-<?= $indiceDia ?>"
                                                value="<?= $indiceDia ?>"
                                            >
                                            <label class="pill-dia-semana" for="dia-sem-<?= $indiceDia ?>">
                                                <?= e($nomeCurto) ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="text-uppercase text-secondary fw-semibold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                                    Duração do bloqueio
                                </div>
                                <div class="atalhos-datas">
                                    <button type="button" class="btn btn-atalho-data ativo" data-duracao-rec="3-meses">3 meses</button>
                                    <button type="button" class="btn btn-atalho-data" data-duracao-rec="6-meses">6 meses</button>
                                    <button type="button" class="btn btn-atalho-data" data-duracao-rec="1-ano">1 ano</button>
                                    <button type="button" class="btn btn-atalho-data" data-duracao-rec="fim-ano">Fim do ano</button>
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-12 col-sm-6">
                                    <label for="data_inicio_rec" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                        A partir de
                                    </label>
                                    <input
                                        type="date"
                                        class="form-control form-control-lg bg-white text-dark border border-secondary-subtle rounded-3 fs-6 campo-data"
                                        id="data_inicio_rec"
                                        name="data_inicio_rec"
                                        min="<?= e($hojeStr) ?>"
                                        value="<?= e($hojeStr) ?>"
                                        required
                                    >
                                </div>

                                <div class="col-12 col-sm-6">
                                    <label for="data_fim_rec" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                        Até
                                    </label>
                                    <input
                                        type="date"
                                        class="form-control form-control-lg bg-white text-dark border border-secondary-subtle rounded-3 fs-6 campo-data"
                                        id="data_fim_rec"
                                        name="data_fim_rec"
                                        min="<?= e($hojeStr) ?>"
                                        value="<?= e($tresMesesStr) ?>"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span id="texto-resumo-recorrencia" class="form-text m-0">Escolha um ou mais dias da semana.</span>
                                <span id="badge-contagem-recorrente" class="badge bg-primary-subtle text-primary rounded-pill d-none"></span>
                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary btn-lg w-100 rounded-3 fw-semibold fs-6 py-2"
                                data-enviando="Salvando..."
                            >
                                Bloquear dia da semana
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Coluna Direita: Lista de Bloqueios Ativos e Anteriores -->
        <div class="col-12 col-lg-7">
            <div class="card border-0 rounded-4 card-bloqueio">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 fw-bold text-dark mb-0">Bloqueios atuais e futuros</h2>
                        <span class="badge bg-primary-subtle text-primary rounded-pill">
                            <?= count($ativos) ?> <?= count($ativos) === 1 ? 'ativo' : 'ativos' ?>
                        </span>
                    </div>

                    <?php
                    // Exibe atalho de remoção em lote se houver 2+ bloqueios no mesmo dia da semana
                    $diasComVarios = array_filter($contagemPorDiaSemana, fn(int $qtd): bool => $qtd >= 2);
                    ?>
                    <?php if ($diasComVarios): ?>
                        <div class="p-2 px-3 rounded-3 bg-light border mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span class="small text-secondary fw-medium">Remover recorrência:</span>
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($diasComVarios as $w => $qtd): ?>
                                    <form method="POST" class="d-inline">
                                        <?= csrfCampo() ?>
                                        <input type="hidden" name="acao" value="excluir_dia_semana">
                                        <input type="hidden" name="dia_semana" value="<?= (int) $w ?>">
                                        <button
                                            type="submit"
                                            class="btn btn-xs btn-outline-danger rounded-pill py-0 px-2"
                                            style="font-size: 0.75rem;"
                                            data-confirma="Remover todos os <?= (int) $qtd ?> bloqueios de <?= e($diasSemanaPlurais[$w]) ?>?"
                                        >
                                            Todas as <?= e($diasSemanaPlurais[$w]) ?> (<?= (int) $qtd ?>)
                                        </button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!$ativos): ?>
                        <div class="p-4 rounded-3 bg-light text-center text-secondary small">
                            Você não tem nenhum bloqueio cadastrado no momento.
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($ativos as $b): ?>
                                <?php
                                $dtIni  = new DateTimeImmutable($b['data_inicio']);
                                $dtFim  = new DateTimeImmutable($b['data_fim']);
                                $dias   = $dtIni->diff($dtFim)->days + 1;
                                $diaIni = $diasSemanaCurtos[(int) $dtIni->format('w')];
                                $diaFim = $diasSemanaCurtos[(int) $dtFim->format('w')];
                                ?>
                                <div class="p-3 rounded-3 d-flex justify-content-between align-items-center gap-3 item-bloqueio">
                                    <div>
                                        <div class="fw-bold text-dark">
                                            <?= e($fmt($b['data_inicio'])) ?>
                                            <span class="fw-normal text-secondary small">(<?= e($diaIni) ?>)</span>
                                            <?php if ($b['data_fim'] !== $b['data_inicio']): ?>
                                                <span class="text-secondary fw-normal mx-1">até</span>
                                                <?= e($fmt($b['data_fim'])) ?>
                                                <span class="fw-normal text-secondary small">(<?= e($diaFim) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-1">
                                            <span class="badge bg-white text-dark border fw-normal">
                                                <?= (int) $dias ?> <?= $dias === 1 ? 'dia bloqueado' : 'dias bloqueados' ?>
                                            </span>
                                        </div>
                                    </div>

                                    <form method="POST" class="flex-shrink-0">
                                        <?= csrfCampo() ?>
                                        <input type="hidden" name="acao" value="excluir">
                                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-outline-danger rounded-3 px-3"
                                            data-confirma="Remover este bloqueio? Você poderá ser escalado(a) nesses dias."
                                        >
                                            Remover
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($passados): ?>
                        <hr class="my-4 text-secondary-subtle">

                        <div>
                            <button
                                type="button"
                                id="btn-ver-passados"
                                class="btn btn-link btn-sm text-secondary text-decoration-none p-0 d-inline-flex align-items-center gap-1 fw-semibold"
                                aria-expanded="false"
                                aria-controls="lista-bloqueios-passados"
                            >
                                <span>Histórico de bloqueios anteriores (<?= count($passados) ?>)</span>
                                <svg id="seta-passados" xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708"/>
                                </svg>
                            </button>

                            <ul id="lista-bloqueios-passados" class="list-group list-group-flush small mt-2 d-none">
                                <?php foreach ($passados as $b): ?>
                                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center text-secondary">
                                        <span>
                                            <?= e($fmt($b['data_inicio'])) ?>
                                            <?php if ($b['data_fim'] !== $b['data_inicio']): ?>
                                                até <?= e($fmt($b['data_fim'])) ?>
                                            <?php endif; ?>
                                        </span>
                                        <form method="POST" class="d-inline">
                                            <?= csrfCampo() ?>
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                            <button type="submit" class="btn btn-link btn-sm text-danger text-decoration-none p-0">
                                                Apagar
                                            </button>
                                        </form>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Fallback para manter "Kosmos" caso includes/topo.php ainda não tenha sido atualizado
    document.querySelectorAll('nav.navbar .navbar-brand, header a').forEach(function (el) {
        if (el.textContent.trim() === 'Escalas') {
            el.textContent = 'Kosmos';
        }
    });

    // Alternância entre abas "Período específico" e "Dia da semana"
    const botoesModo = document.querySelectorAll('.btn-modo-bloqueio');
    const painelPeriodo = document.getElementById('painel-periodo');
    const painelRecorrente = document.getElementById('painel-recorrente');

    botoesModo.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const alvo = btn.getAttribute('data-modo-alvo');
            botoesModo.forEach(function (b) {
                b.classList.remove('ativo');
                b.setAttribute('aria-selected', 'false');
            });
            btn.classList.add('ativo');
            btn.setAttribute('aria-selected', 'true');

            if (alvo === 'painel-recorrente') {
                painelPeriodo.classList.add('d-none');
                painelRecorrente.classList.remove('d-none');
            } else {
                painelRecorrente.classList.add('d-none');
                painelPeriodo.classList.remove('d-none');
            }
        });
    });

    // Utilitários de data local
    function formatarDataLocal(data) {
        const ano = data.getFullYear();
        const mes = String(data.getMonth() + 1).padStart(2, '0');
        const dia = String(data.getDate()).padStart(2, '0');
        return `${ano}-${mes}-${dia}`;
    }

    function adicionarDias(base, dias) {
        return new Date(base.getFullYear(), base.getMonth(), base.getDate() + dias);
    }

    function adicionarMeses(base, meses) {
        return new Date(base.getFullYear(), base.getMonth() + meses, base.getDate());
    }

    // ---------------------------------------------------------
    // Lógica do Modo 1: Período específico
    // ---------------------------------------------------------
    const inputInicio = document.getElementById('data_inicio');
    const inputFim = document.getElementById('data_fim');
    const badgeDias = document.getElementById('badge-contagem-dias');
    const botoesAtalho = document.querySelectorAll('[data-atalho-periodo]');

    function limparAtalhoAtivo() {
        botoesAtalho.forEach(function (b) {
            b.classList.remove('ativo');
        });
    }

    function atualizarContagemDias() {
        if (!inputInicio || !inputFim || !badgeDias) return;
        if (!inputInicio.value || !inputFim.value) {
            badgeDias.classList.add('d-none');
            return;
        }

        const d1 = new Date(inputInicio.value + 'T00:00:00');
        const d2 = new Date(inputFim.value + 'T00:00:00');
        const diff = Math.round((d2 - d1) / 86400000) + 1;

        if (diff >= 1) {
            badgeDias.textContent = diff === 1 ? '1 dia' : diff + ' dias';
            badgeDias.classList.remove('d-none');
        } else {
            badgeDias.classList.add('d-none');
        }
    }

    function aplicarPeriodo(inicioDate, fimDate) {
        if (!inputInicio || !inputFim) return;
        const iniStr = formatarDataLocal(inicioDate);
        const fimStr = formatarDataLocal(fimDate);
        inputInicio.value = iniStr;
        inputFim.min = iniStr;
        inputFim.value = fimStr;
        atualizarContagemDias();
    }

    botoesAtalho.forEach(function (botao) {
        botao.addEventListener('click', function () {
            const agora = new Date();
            const hoje = new Date(agora.getFullYear(), agora.getMonth(), agora.getDate());
            const diaSemana = hoje.getDay();
            const tipo = botao.getAttribute('data-atalho-periodo');

            limparAtalhoAtivo();
            botao.classList.add('ativo');

            if (tipo === 'hoje') {
                aplicarPeriodo(hoje, hoje);
            } else if (tipo === 'fim-semana') {
                if (diaSemana === 0) {
                    aplicarPeriodo(hoje, hoje);
                } else if (diaSemana === 6) {
                    aplicarPeriodo(hoje, adicionarDias(hoje, 1));
                } else {
                    aplicarPeriodo(adicionarDias(hoje, 6 - diaSemana), adicionarDias(hoje, 7 - diaSemana));
                }
            } else if (tipo === 'proximo-domingo') {
                const diasAteDomingo = diaSemana === 0 ? 7 : 7 - diaSemana;
                const domingo = adicionarDias(hoje, diasAteDomingo);
                aplicarPeriodo(domingo, domingo);
            } else if (tipo === 'sete-dias') {
                aplicarPeriodo(hoje, adicionarDias(hoje, 6));
            }
        });
    });

    if (inputInicio && inputFim) {
        inputInicio.addEventListener('change', function () {
            limparAtalhoAtivo();
            if (inputInicio.value) {
                inputFim.min = inputInicio.value;
                if (!inputFim.value || inputFim.value < inputInicio.value) {
                    inputFim.value = inputInicio.value;
                }
            }
            atualizarContagemDias();
        });

        inputFim.addEventListener('change', function () {
            limparAtalhoAtivo();
            atualizarContagemDias();
        });
    }

    // ---------------------------------------------------------
    // Lógica do Modo 2: Recorrente por dia da semana
    // ---------------------------------------------------------
    const checksDias = document.querySelectorAll('.chk-dia-semana');
    const botoesDuracaoRec = document.querySelectorAll('[data-duracao-rec]');
    const inputInicioRec = document.getElementById('data_inicio_rec');
    const inputFimRec = document.getElementById('data_fim_rec');
    const textoResumoRec = document.getElementById('texto-resumo-recorrencia');
    const badgeContagemRec = document.getElementById('badge-contagem-recorrente');
    const nomesDiasPlurais = ['domingos', 'segundas', 'terças', 'quartas', 'quintas', 'sextas', 'sábados'];

    function atualizarPreviaRecorrencia() {
        if (!inputInicioRec || !inputFimRec || !badgeContagemRec || !textoResumoRec) return;

        const selecionados = [];
        checksDias.forEach(function (chk) {
            if (chk.checked) {
                selecionados.push(parseInt(chk.value, 10));
            }
        });

        if (selecionados.length === 0) {
            textoResumoRec.textContent = 'Escolha um ou mais dias da semana.';
            badgeContagemRec.classList.add('d-none');
            return;
        }

        const nomes = selecionados.map(function (d) { return nomesDiasPlurais[d]; });
        textoResumoRec.textContent = 'Todas as ' + nomes.join(', ');

        if (!inputInicioRec.value || !inputFimRec.value || inputFimRec.value < inputInicioRec.value) {
            badgeContagemRec.classList.add('d-none');
            return;
        }

        let cursor = new Date(inputInicioRec.value + 'T00:00:00');
        const fim = new Date(inputFimRec.value + 'T00:00:00');
        let total = 0;

        while (cursor <= fim && total <= 400) {
            if (selecionados.indexOf(cursor.getDay()) !== -1) {
                total++;
            }
            cursor = adicionarDias(cursor, 1);
        }

        badgeContagemRec.textContent = total === 1 ? '1 data' : total + ' datas';
        badgeContagemRec.classList.remove('d-none');
    }

    checksDias.forEach(function (chk) {
        chk.addEventListener('change', atualizarPreviaRecorrencia);
    });

    botoesDuracaoRec.forEach(function (btn) {
        btn.addEventListener('click', function () {
            botoesDuracaoRec.forEach(function (b) { b.classList.remove('ativo'); });
            btn.classList.add('ativo');

            const base = inputInicioRec && inputInicioRec.value
                ? new Date(inputInicioRec.value + 'T00:00:00')
                : new Date();
            const tipo = btn.getAttribute('data-duracao-rec');
            let fim = base;

            if (tipo === '3-meses') {
                fim = adicionarMeses(base, 3);
            } else if (tipo === '6-meses') {
                fim = adicionarMeses(base, 6);
            } else if (tipo === '1-ano') {
                fim = adicionarDias(base, 365);
            } else if (tipo === 'fim-ano') {
                fim = new Date(base.getFullYear(), 11, 31);
            }

            if (inputFimRec) {
                inputFimRec.value = formatarDataLocal(fim);
            }
            atualizarPreviaRecorrencia();
        });
    });

    if (inputInicioRec && inputFimRec) {
        inputInicioRec.addEventListener('change', function () {
            if (inputInicioRec.value) {
                inputFimRec.min = inputInicioRec.value;
                if (inputFimRec.value < inputInicioRec.value) {
                    inputFimRec.value = inputInicioRec.value;
                }
            }
            atualizarPreviaRecorrencia();
        });

        inputFimRec.addEventListener('change', function () {
            botoesDuracaoRec.forEach(function (b) { b.classList.remove('ativo'); });
            atualizarPreviaRecorrencia();
        });
    }

    // Expandir/recolher histórico de bloqueios anteriores
    const btnPassados = document.getElementById('btn-ver-passados');
    const listaPassados = document.getElementById('lista-bloqueios-passados');
    if (btnPassados && listaPassados) {
        btnPassados.addEventListener('click', function () {
            const oculto = listaPassados.classList.toggle('d-none');
            btnPassados.setAttribute('aria-expanded', String(!oculto));
        });
    }
})();
</script>

<?php include __DIR__ . '/includes/rodape.php'; ?>