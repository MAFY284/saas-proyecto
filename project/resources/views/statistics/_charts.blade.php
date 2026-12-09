<script>
window.StatisticsCharts = (() => {
    const MPL = {
        blue: '#1f77b4',
        orange: '#ff7f0e',
        green: '#2ca02c',
        red: '#d62728',
        purple: '#9467bd',
        amber: '#e6ab02',
        slate: '#7f7f7f',
        spine: '#333333',
        grid: '#d9d9d9',
        text: '#1f2937',
        muted: '#6b7280',
        font: '11px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
        fontBold: 'bold 12px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
        fontTitle: 'bold 13px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
    };

    function setupCanvas(canvasId) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return null;
        const rect = canvas.parentElement.getBoundingClientRect();
        const width = Math.max(280, Math.floor(rect.width));
        const height = Math.max(220, Math.floor(rect.height));
        const dpr = window.devicePixelRatio || 1;
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, width, height);
        return { ctx, width, height, canvas };
    }

    function niceMax(value) {
        if (value <= 0) return 5;
        if (value <= 5) return Math.max(4, Math.ceil(value + 1));
        const magnitude = Math.pow(10, Math.floor(Math.log10(value)));
        const step = magnitude / 2;
        return Math.ceil((value * 1.15) / step) * step;
    }

    function drawLegend(ctx, items, x, y) {
        ctx.font = MPL.font;
        const paddingX = 8;
        const paddingY = 5;
        const boxSize = 10;
        const gap = 12;
        let totalWidth = paddingX * 2;

        items.forEach((item, idx) => {
            totalWidth += boxSize + 5 + ctx.measureText(item.label).width;
            if (idx < items.length - 1) totalWidth += gap;
        });

        const startX = x - totalWidth;
        ctx.fillStyle = 'rgba(255, 255, 255, 0.92)';
        ctx.strokeStyle = '#cccccc';
        ctx.lineWidth = 1;
        ctx.fillRect(startX, y, totalWidth, 22);
        ctx.strokeRect(startX, y, totalWidth, 22);

        let cursor = startX + paddingX;
        items.forEach((item) => {
            ctx.fillStyle = item.color;
            ctx.fillRect(cursor, y + paddingY + 1, boxSize, boxSize);
            ctx.strokeStyle = '#333333';
            ctx.lineWidth = 0.6;
            ctx.strokeRect(cursor, y + paddingY + 1, boxSize, boxSize);
            cursor += boxSize + 5;

            ctx.fillStyle = MPL.text;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText(item.label, cursor, y + 11);
            cursor += ctx.measureText(item.label).width + gap;
        });
    }

    function drawEmptyPlot(ctx, width, height, title, message) {
        const pad = { top: 38, right: 20, bottom: 32, left: 42 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        ctx.fillStyle = MPL.text;
        ctx.font = MPL.fontTitle;
        ctx.textAlign = 'center';
        ctx.fillText(title, width / 2, 20);

        ctx.strokeStyle = MPL.spine;
        ctx.lineWidth = 1;
        ctx.strokeRect(pad.left, pad.top, plotW, plotH);

        ctx.fillStyle = MPL.muted;
        ctx.font = MPL.font;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(message, pad.left + plotW / 2, pad.top + plotH / 2);
    }

    function renderTeamComparison(stats) {
        const setup = setupCanvas('chart-team-comparison');
        if (!setup) return;
        const { ctx, width, height } = setup;

        const local = stats.teams.local;
        const visitor = stats.teams.visitor;
        const categories = ['Goles', 'Amarillas', 'R. Directas', 'R. Indirectas'];
        const localVals = [local.goals, local.yellow_cards, local.direct_red_cards, local.indirect_red_cards];
        const visitorVals = [visitor.goals, visitor.yellow_cards, visitor.direct_red_cards, visitor.indirect_red_cards];

        const maxVal = niceMax(Math.max(...localVals, ...visitorVals, 0));
        const pad = { top: 48, right: 18, bottom: 44, left: 46 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        ctx.fillStyle = MPL.text;
        ctx.font = MPL.fontTitle;
        ctx.textAlign = 'center';
        ctx.fillText('Eventos del Partido por Equipo', width / 2, 18);

        const ticks = 5;
        ctx.font = MPL.font;
        for (let i = 0; i <= ticks; i++) {
            const val = (maxVal / ticks) * i;
            const y = pad.top + plotH - (val / maxVal) * plotH;

            ctx.save();
            ctx.strokeStyle = MPL.grid;
            ctx.setLineDash([3, 3]);
            ctx.beginPath();
            ctx.moveTo(pad.left, y);
            ctx.lineTo(pad.left + plotW, y);
            ctx.stroke();
            ctx.restore();

            ctx.strokeStyle = MPL.spine;
            ctx.beginPath();
            ctx.moveTo(pad.left - 4, y);
            ctx.lineTo(pad.left, y);
            ctx.stroke();

            ctx.fillStyle = MPL.text;
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            ctx.fillText(Number.isInteger(val) ? String(val) : val.toFixed(1), pad.left - 7, y);
        }

        const groupW = plotW / categories.length;
        const barW = Math.min(34, groupW * 0.3);
        const barGap = 4;

        categories.forEach((cat, idx) => {
            const centerX = pad.left + groupW * idx + groupW / 2;
            const x1 = centerX - barW - barGap / 2;
            const x2 = centerX + barGap / 2;

            const h1 = (localVals[idx] / maxVal) * plotH;
            const h2 = (visitorVals[idx] / maxVal) * plotH;

            ctx.fillStyle = MPL.blue;
            ctx.fillRect(x1, pad.top + plotH - h1, barW, h1);
            ctx.strokeStyle = '#144f7a';
            ctx.lineWidth = 0.8;
            ctx.strokeRect(x1, pad.top + plotH - h1, barW, h1);

            ctx.fillStyle = MPL.orange;
            ctx.fillRect(x2, pad.top + plotH - h2, barW, h2);
            ctx.strokeStyle = '#b85600';
            ctx.strokeRect(x2, pad.top + plotH - h2, barW, h2);

            ctx.fillStyle = MPL.text;
            ctx.font = MPL.fontBold;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            ctx.fillText(String(localVals[idx]), x1 + barW / 2, pad.top + plotH - h1 - 3);
            ctx.fillText(String(visitorVals[idx]), x2 + barW / 2, pad.top + plotH - h2 - 3);

            ctx.strokeStyle = MPL.spine;
            ctx.beginPath();
            ctx.moveTo(centerX, pad.top + plotH);
            ctx.lineTo(centerX, pad.top + plotH + 4);
            ctx.stroke();

            ctx.font = MPL.font;
            ctx.textBaseline = 'top';
            ctx.fillText(cat, centerX, pad.top + plotH + 7);
        });

        ctx.save();
        ctx.translate(14, pad.top + plotH / 2);
        ctx.rotate(-Math.PI / 2);
        ctx.fillStyle = MPL.text;
        ctx.font = MPL.font;
        ctx.textAlign = 'center';
        ctx.fillText('Cantidad', 0, 0);
        ctx.restore();

        ctx.strokeStyle = MPL.spine;
        ctx.lineWidth = 1;
        ctx.strokeRect(pad.left, pad.top, plotW, plotH);

        drawLegend(ctx, [
            { label: local.name.slice(0, 16), color: MPL.blue },
            { label: visitor.name.slice(0, 16), color: MPL.orange },
        ], pad.left + plotW - 4, 24);
    }

    function renderScorers(stats) {
        const setup = setupCanvas('chart-scorers');
        if (!setup) return;
        const { ctx, width, height } = setup;

        let scorers = (stats.scorers || []).slice(0, 8);
        let chartTitle = 'Goles por Jugador';

        if (scorers.length === 0) {
            const localGoals = Number(stats.teams.local.goals || 0);
            const visitorGoals = Number(stats.teams.visitor.goals || 0);
            if (localGoals > 0 || visitorGoals > 0) {
                chartTitle = 'Goles por Equipo (Marcador)';
                scorers = [
                    { name: stats.teams.local.name, goals: localGoals, side: 'local' },
                    { name: stats.teams.visitor.name, goals: visitorGoals, side: 'visitor' },
                ];
            } else {
                drawEmptyPlot(ctx, width, height, 'Goleadores del Partido', 'Sin goles registrados en la cédula');
                return;
            }
        }

        const maxGoals = niceMax(Math.max(...scorers.map((s) => s.goals), 1));
        const pad = { top: 46, right: 34, bottom: 38, left: 135 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        ctx.fillStyle = MPL.text;
        ctx.font = MPL.fontTitle;
        ctx.textAlign = 'center';
        ctx.fillText(chartTitle, width / 2, 18);

        const ticks = Math.min(5, Math.max(2, Math.round(maxGoals)));
        ctx.font = MPL.font;
        for (let i = 0; i <= ticks; i++) {
            const val = (maxGoals / ticks) * i;
            const x = pad.left + (val / maxGoals) * plotW;

            ctx.save();
            ctx.strokeStyle = MPL.grid;
            ctx.setLineDash([3, 3]);
            ctx.beginPath();
            ctx.moveTo(x, pad.top);
            ctx.lineTo(x, pad.top + plotH);
            ctx.stroke();
            ctx.restore();

            ctx.strokeStyle = MPL.spine;
            ctx.beginPath();
            ctx.moveTo(x, pad.top + plotH);
            ctx.lineTo(x, pad.top + plotH + 4);
            ctx.stroke();

            ctx.fillStyle = MPL.text;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            ctx.fillText(Number.isInteger(val) ? String(val) : val.toFixed(1), x, pad.top + plotH + 7);
        }

        const rowH = plotH / scorers.length;
        const barH = Math.min(24, rowH * 0.62);

        scorers.forEach((scorer, idx) => {
            const centerY = pad.top + rowH * idx + rowH / 2;
            const barW = (scorer.goals / maxGoals) * plotW;
            const color = scorer.side === 'local' ? MPL.blue : (scorer.side === 'visitor' ? MPL.orange : MPL.green);

            ctx.fillStyle = color;
            ctx.fillRect(pad.left, centerY - barH / 2, barW, barH);
            ctx.strokeStyle = '#333333';
            ctx.lineWidth = 0.7;
            ctx.strokeRect(pad.left, centerY - barH / 2, barW, barH);

            const label = scorer.name.length > 18 ? scorer.name.slice(0, 17) + '…' : scorer.name;
            ctx.fillStyle = MPL.text;
            ctx.font = MPL.font;
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            ctx.fillText(label, pad.left - 8, centerY);

            ctx.font = MPL.fontBold;
            ctx.textAlign = 'left';
            ctx.fillText(String(scorer.goals), pad.left + barW + 6, centerY);
        });

        ctx.fillStyle = MPL.text;
        ctx.font = MPL.font;
        ctx.textAlign = 'center';
        ctx.fillText('Goles', pad.left + plotW / 2, height - 10);

        ctx.strokeStyle = MPL.spine;
        ctx.lineWidth = 1;
        ctx.strokeRect(pad.left, pad.top, plotW, plotH);

        drawLegend(ctx, [
            { label: stats.teams.local.name.slice(0, 14), color: MPL.blue },
            { label: stats.teams.visitor.name.slice(0, 14), color: MPL.orange },
        ], pad.left + plotW, 24);
    }

    function renderDiscipline(stats) {
        const setup = setupCanvas('chart-discipline');
        if (!setup) return;
        const { ctx, width, height } = setup;

        const totals = stats.totals;
        const slices = [
            { label: 'Amarillas', value: totals.yellow_cards, color: MPL.amber },
            { label: 'Rojas directas', value: totals.direct_red_cards, color: MPL.red },
            { label: 'Rojas indirectas', value: totals.indirect_red_cards, color: MPL.purple },
        ].filter((s) => s.value > 0);

        if (slices.length === 0) {
            drawEmptyPlot(ctx, width, height, 'Distribución de Tarjetas', 'Partido limpio: sin tarjetas registradas');
            return;
        }

        ctx.fillStyle = MPL.text;
        ctx.font = MPL.fontTitle;
        ctx.textAlign = 'center';
        ctx.fillText('Distribución de Tarjetas', width / 2, 18);

        const total = slices.reduce((sum, s) => sum + s.value, 0);
        const radius = Math.min(width * 0.27, height * 0.34);
        const cx = width * 0.38;
        const cy = height * 0.56;

        let startAngle = -Math.PI / 2;
        slices.forEach((slice) => {
            const angle = (slice.value / total) * Math.PI * 2;
            const endAngle = startAngle + angle;

            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.arc(cx, cy, radius, startAngle, endAngle);
            ctx.closePath();
            ctx.fillStyle = slice.color;
            ctx.fill();
            ctx.strokeStyle = '#ffffff';
            ctx.lineWidth = 1.5;
            ctx.stroke();

            const midAngle = startAngle + angle / 2;
            const pct = Math.round((slice.value / total) * 100);
            if (pct >= 8) {
                const lx = cx + Math.cos(midAngle) * (radius * 0.62);
                const ly = cy + Math.sin(midAngle) * (radius * 0.62);
                ctx.fillStyle = '#ffffff';
                ctx.font = MPL.fontBold;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(`${pct}%`, lx, ly);
            }

            startAngle = endAngle;
        });

        const legX = width * 0.66;
        const legY = cy - (slices.length * 24) / 2;
        const legW = Math.min(165, width - legX - 12);
        const legH = slices.length * 24 + 14;

        ctx.fillStyle = 'rgba(255,255,255,0.95)';
        ctx.strokeStyle = '#cccccc';
        ctx.lineWidth = 1;
        ctx.fillRect(legX, legY, legW, legH);
        ctx.strokeRect(legX, legY, legW, legH);

        slices.forEach((slice, idx) => {
            const y = legY + 12 + idx * 24;
            ctx.fillStyle = slice.color;
            ctx.fillRect(legX + 10, y, 12, 12);
            ctx.strokeStyle = '#333333';
            ctx.lineWidth = 0.6;
            ctx.strokeRect(legX + 10, y, 12, 12);

            ctx.fillStyle = MPL.text;
            ctx.font = MPL.font;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText(`${slice.label} (${slice.value})`, legX + 28, y + 6);
        });
    }

    function renderLineup(stats) {
        const setup = setupCanvas('chart-lineup');
        if (!setup) return;
        const { ctx, width, height } = setup;

        const local = stats.teams.local;
        const visitor = stats.teams.visitor;
        const teams = [local, visitor];
        const maxPlayers = niceMax(Math.max(local.players_count, visitor.players_count, 0));

        if (local.players_count === 0 && visitor.players_count === 0) {
            drawEmptyPlot(ctx, width, height, 'Alineación Registrada', 'Sin jugadores registrados en la cédula');
            return;
        }

        const pad = { top: 48, right: 18, bottom: 44, left: 46 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        ctx.fillStyle = MPL.text;
        ctx.font = MPL.fontTitle;
        ctx.textAlign = 'center';
        ctx.fillText('Titulares y Suplentes por Equipo', width / 2, 18);

        const ticks = 5;
        ctx.font = MPL.font;
        for (let i = 0; i <= ticks; i++) {
            const val = (maxPlayers / ticks) * i;
            const y = pad.top + plotH - (val / maxPlayers) * plotH;

            ctx.save();
            ctx.strokeStyle = MPL.grid;
            ctx.setLineDash([3, 3]);
            ctx.beginPath();
            ctx.moveTo(pad.left, y);
            ctx.lineTo(pad.left + plotW, y);
            ctx.stroke();
            ctx.restore();

            ctx.strokeStyle = MPL.spine;
            ctx.beginPath();
            ctx.moveTo(pad.left - 4, y);
            ctx.lineTo(pad.left, y);
            ctx.stroke();

            ctx.fillStyle = MPL.text;
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            ctx.fillText(Number.isInteger(val) ? String(val) : val.toFixed(1), pad.left - 7, y);
        }

        const slotW = plotW / teams.length;
        const barW = Math.min(72, slotW * 0.42);

        teams.forEach((team, idx) => {
            const centerX = pad.left + slotW * idx + slotW / 2;
            const x = centerX - barW / 2;
            const starterH = (team.starters / maxPlayers) * plotH;
            const subH = (team.substitutes / maxPlayers) * plotH;

            const starterY = pad.top + plotH - starterH;
            ctx.fillStyle = MPL.green;
            ctx.fillRect(x, starterY, barW, starterH);
            ctx.strokeStyle = '#1b6e1b';
            ctx.lineWidth = 0.8;
            ctx.strokeRect(x, starterY, barW, starterH);

            const subY = starterY - subH;
            ctx.fillStyle = MPL.slate;
            ctx.fillRect(x, subY, barW, subH);
            ctx.strokeStyle = '#4b5563';
            ctx.strokeRect(x, subY, barW, subH);

            ctx.fillStyle = '#ffffff';
            ctx.font = MPL.fontBold;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            if (starterH >= 18) {
                ctx.fillText(String(team.starters), centerX, starterY + starterH / 2);
            }
            if (subH >= 18) {
                ctx.fillText(String(team.substitutes), centerX, subY + subH / 2);
            }

            ctx.fillStyle = MPL.text;
            ctx.textBaseline = 'bottom';
            ctx.fillText(`Total: ${team.players_count}`, centerX, subY - 4);

            const name = team.name.length > 20 ? team.name.slice(0, 19) + '…' : team.name;
            ctx.font = MPL.font;
            ctx.textBaseline = 'top';
            ctx.fillText(name, centerX, pad.top + plotH + 7);
        });

        ctx.save();
        ctx.translate(14, pad.top + plotH / 2);
        ctx.rotate(-Math.PI / 2);
        ctx.fillStyle = MPL.text;
        ctx.font = MPL.font;
        ctx.textAlign = 'center';
        ctx.fillText('Jugadores', 0, 0);
        ctx.restore();

        ctx.strokeStyle = MPL.spine;
        ctx.lineWidth = 1;
        ctx.strokeRect(pad.left, pad.top, plotW, plotH);

        drawLegend(ctx, [
            { label: 'Titulares', color: MPL.green },
            { label: 'Suplentes', color: MPL.slate },
        ], pad.left + plotW - 4, 24);
    }

    return {
        renderAll(stats) {
            if (!stats) return;
            renderTeamComparison(stats);
            renderScorers(stats);
            renderDiscipline(stats);
            renderLineup(stats);
        },
    };
})();
</script>
