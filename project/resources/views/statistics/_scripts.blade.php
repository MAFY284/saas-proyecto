@push('scripts')
    @include('statistics._charts')

    <script>
    (() => {
        const DATA_URL = @json(route('statistics.data'));
        const INDEX_URL = @json(route('statistics.index'));
        const POLL_INTERVAL_MS = 4000;

        const state = {
            cards: @json($cards),
            selectedCardId: @json($selectedCardId),
            stats: @json($stats),
            version: @json($syncVersion),
            teamFilter: 'all',
            isFetching: false,
        };

        const el = {
            selector: document.getElementById('match-selector'),
            refreshBtn: document.getElementById('refresh-stats-btn'),
            syncDot: document.getElementById('sync-dot'),
            syncStatus: document.getElementById('sync-status'),
            emptyState: document.getElementById('stats-empty-state'),
            dashboard: document.getElementById('stats-dashboard'),
            tournament: document.getElementById('stat-tournament'),
            matchLabel: document.getElementById('stat-match-label'),
            matchMeta: document.getElementById('stat-match-meta'),
            score: document.getElementById('stat-score'),
            obsBox: document.getElementById('stat-observations-box'),
            obsText: document.getElementById('stat-observations'),
            kpiPlayers: document.getElementById('kpi-players'),
            kpiPlayersSub: document.getElementById('kpi-players-sub'),
            kpiGoals: document.getElementById('kpi-goals'),
            kpiGoalsSub: document.getElementById('kpi-goals-sub'),
            kpiYellow: document.getElementById('kpi-yellow'),
            kpiRed: document.getElementById('kpi-red'),
            kpiRedSub: document.getElementById('kpi-red-sub'),
            tbody: document.getElementById('stats-players-tbody'),
            filterLocalBtn: document.getElementById('filter-local-btn'),
            filterVisitorBtn: document.getElementById('filter-visitor-btn'),
            filterBtns: Array.from(document.querySelectorAll('.team-filter-btn')),
        };

        function escapeHtml(value) {
            return String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        function renderCharts() {
            if (window.StatisticsCharts && state.stats) {
                window.StatisticsCharts.renderAll(state.stats);
            }
        }

        function renderSelector() {
            el.selector.innerHTML = '';

            if (!state.cards || state.cards.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = 'No hay cédulas activas';
                el.selector.appendChild(opt);
                el.selector.disabled = true;
                return;
            }

            el.selector.disabled = false;
            state.cards.forEach((card) => {
                const opt = document.createElement('option');
                opt.value = String(card.id);
                opt.textContent = card.option_label;
                opt.selected = Number(card.id) === Number(state.selectedCardId);
                el.selector.appendChild(opt);
            });
        }

        function renderPlayersTable() {
            if (!state.stats) return;
            const rows = (state.stats.players || []).filter((p) => {
                if (state.teamFilter === 'all') return true;
                return p.side === state.teamFilter;
            });

            if (rows.length === 0) {
                el.tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-sm text-gray-500">
                            Sin registros de jugadores para este filtro.
                        </td>
                    </tr>
                `;
                return;
            }

            el.tbody.innerHTML = rows.map((p) => {
                const jersey = p.jersey_number
                    ? `<span class="mr-1.5 inline-block rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold text-gray-600">#${escapeHtml(p.jersey_number)}</span>`
                    : '';
                const sideBadge = p.side === 'local'
                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                    : (p.side === 'visitor' ? 'bg-orange-50 text-orange-700 border-orange-200' : 'bg-gray-100 text-gray-600 border-gray-200');
                const roleBadge = p.is_starter
                    ? 'bg-emerald-50 text-emerald-700'
                    : 'bg-gray-100 text-gray-600';

                return `
                    <tr class="border-b border-gray-100 hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-800">${jersey}${escapeHtml(p.name)}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-md border px-2 py-0.5 text-xs font-medium ${sideBadge}">
                                ${escapeHtml(p.team_name)}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${roleBadge}">
                                ${escapeHtml(p.role_label)}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center font-semibold text-gray-800">${p.goals}</td>
                        <td class="px-4 py-3 text-center ${p.yellow_cards > 0 ? 'font-semibold text-amber-600' : 'text-gray-400'}">${p.yellow_cards}</td>
                        <td class="px-4 py-3 text-center ${p.direct_red_cards > 0 ? 'font-semibold text-red-600' : 'text-gray-400'}">${p.direct_red_cards}</td>
                        <td class="px-4 py-3 text-center ${p.indirect_red_cards > 0 ? 'font-semibold text-purple-600' : 'text-gray-400'}">${p.indirect_red_cards}</td>
                    </tr>
                `;
            }).join('');
        }

        function renderAll() {
            renderSelector();

            if (!state.stats) {
                el.emptyState.classList.remove('hidden');
                el.dashboard.classList.add('hidden');
                return;
            }

            el.emptyState.classList.add('hidden');
            el.dashboard.classList.remove('hidden');

            const { card, totals, teams } = state.stats;

            el.tournament.textContent = card.tournament !== '—'
                ? `${card.tournament}${card.matchday ? ` · Jornada ${card.matchday}` : ''}`
                : 'Partido con cédula arbitral';
            el.matchLabel.textContent = card.match_label;
            el.matchMeta.textContent = `Fecha: ${card.match_date} · Cancha: ${card.field} (${card.city}) · Árbitro principal: ${card.main_referee}`;
            el.score.textContent = card.score_label;

            if (card.observations) {
                el.obsText.textContent = card.observations;
                el.obsBox.classList.remove('hidden');
            } else {
                el.obsBox.classList.add('hidden');
            }

            el.kpiPlayers.textContent = String(totals.players);
            el.kpiPlayersSub.textContent = `${totals.starters} titulares · ${totals.substitutes} suplentes`;
            el.kpiGoals.textContent = String(totals.goals ?? totals.goals_in_entries ?? 0);
            el.kpiGoalsSub.textContent = `${teams.local.name}: ${teams.local.goals} · ${teams.visitor.name}: ${teams.visitor.goals}`;
            el.kpiYellow.textContent = String(totals.yellow_cards);
            const totalRed = totals.direct_red_cards + totals.indirect_red_cards;
            el.kpiRed.textContent = String(totalRed);
            el.kpiRedSub.textContent = `${totals.direct_red_cards} directas · ${totals.indirect_red_cards} indirectas`;

            el.filterLocalBtn.textContent = teams.local.name;
            el.filterVisitorBtn.textContent = teams.visitor.name;

            renderPlayersTable();
            requestAnimationFrame(renderCharts);
        }

        function setSyncIndicator(text, active = true) {
            el.syncStatus.textContent = text;
            el.syncDot.style.backgroundColor = active ? '#10b981' : '#f59e0b';
        }

        async function fetchStatistics({ cardId = state.selectedCardId, force = false } = {}) {
            if (state.isFetching) return;
            state.isFetching = true;

            if (force) {
                setSyncIndicator('Actualizando...', false);
            }

            try {
                const params = new URLSearchParams();
                if (cardId) params.set('card_id', String(cardId));
                if (!force && state.version) params.set('version', state.version);
                if (force) params.set('force', '1');

                const response = await fetch(`${DATA_URL}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = await response.json();
                state.version = payload.version;

                if (payload.changed) {
                    state.cards = payload.cards || [];
                    state.selectedCardId = payload.selected_card_id;
                    state.stats = payload.stats;
                    state.teamFilter = 'all';
                    updateFilterButtons();
                    renderAll();

                    const nextUrl = state.selectedCardId
                        ? `${INDEX_URL}?card_id=${state.selectedCardId}`
                        : INDEX_URL;
                    window.history.replaceState({}, '', nextUrl);
                }

                const time = new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                setSyncIndicator(`Sincronizado (${time})`, true);
            } catch (err) {
                setSyncIndicator('Error de sincronización', false);
            } finally {
                state.isFetching = false;
            }
        }

        function updateFilterButtons() {
            el.filterBtns.forEach((btn) => {
                const active = btn.dataset.teamFilter === state.teamFilter;
                btn.className = active
                    ? 'team-filter-btn cursor-pointer rounded-md bg-white px-3 py-1 font-semibold text-gray-800 shadow-xs'
                    : 'team-filter-btn cursor-pointer rounded-md px-3 py-1 font-medium text-gray-600 hover:text-gray-800';
            });
        }

        el.selector.addEventListener('change', (e) => {
            const nextId = e.target.value ? Number(e.target.value) : null;
            if (!nextId) return;
            state.selectedCardId = nextId;
            fetchStatistics({ cardId: nextId, force: true });
        });

        el.refreshBtn.addEventListener('click', () => {
            fetchStatistics({ cardId: state.selectedCardId, force: true });
        });

        el.filterBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                state.teamFilter = btn.dataset.teamFilter || 'all';
                updateFilterButtons();
                renderPlayersTable();
            });
        });

        document.querySelectorAll('[data-download-chart]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const canvas = document.getElementById(btn.dataset.downloadChart);
                if (!canvas) return;
                const link = document.createElement('a');
                link.download = `${btn.dataset.downloadChart}-${state.selectedCardId || 'partido'}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
            });
        });

        let resizeTimer = null;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(renderCharts, 120);
        });

        // Polling en tiempo real mientras la pestaña está activa
        setInterval(() => {
            if (document.visibilityState === 'visible') {
                fetchStatistics({ cardId: state.selectedCardId, force: false });
            }
        }, POLL_INTERVAL_MS);

        renderAll();
    })();
    </script>
@endpush
