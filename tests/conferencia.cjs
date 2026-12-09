/** node tests/conferencia.cjs; sem dependências. Testa a comparação entre o retorno do RM e o dashboard. */
const assert = require('assert/strict');
const {compare} = require('../dashboard-rematriculas/assets/js/conferencia.js');

const rm = (ra, aluno, turma, integral, cond, incond, final, venc, extra = {}) => ({ra, aluno, turma, valor_integral: integral, desc_condicional: cond, desc_incondicional: incond, valor_final: final, data_vencimento: venc, res_financeiro: 'RESP', status: 'A Vencer', ...extra});
const dash = (ra, nome, turma, base, incond, indic, irmaos, vencimento, extra = {}) => ({id: ra, ra, nome, turma, novo: false, status: 1, arquivado: 0, valor_base: base, desc_condicional: 103, desc_incondicional: incond, desc_indicacao: indic, desc_irmaos: irmaos, vencimento, parcelas: 12, ...extra});

const totvs = [
    rm('203279', 'GIOVANNA GUIGUER ARNDT', '2SERIEBM', 1523, 103, 0, 1420, '2027-01-30'),
    rm('300022', 'AMANDA VIVANCO', '8ANOV', 1293, 103, 100, 1090, '2027-01-05'),
    rm('400332', 'LEVI HEITOR KONDAGESKI', '6ANOM', 1293, 103, 0, 1190, '2027-01-05'),
    rm('400339', 'PEDRO AUGUSTO RAVANEDA ROCHA', '6ANOM', 1293, 103, 0, 1190, '2027-01-05'),
    rm('400343', 'BERNARDO FERREIRA LITTIERE', '1SERIEAM', 1523, 103, 0, 1420, '2027-01-05'),
    rm('400352', 'LARISSA SCHIRMER DA SILVA', '6ANOM', 1293, 103, 640, 550, '2027-01-05'),
    rm('400354', 'LIVIA DE CARVALHO VELOZO', '6ANOM', 1293, 103, 590, 600, '2027-01-05'),
    rm('400354', 'LIVIA DE CARVALHO VELOZO', '6ANOM', 1293, 103, 590, 600, '2027-01-05'),
    rm('999999', 'ALUNO SÓ NO RM', '7ANOM', 1293, 103, 0, 1190, '2027-01-05'),
    rm('400356', 'LARA MURA LUGARINI', '1SERIEAM', null, 103, 0, 1420, '2027-01-05'),
];
const alunos = [
    dash('203279', 'GIOVANNA GUIGUER ARNDT', '2ª Série B M', 1523, 0, 0, 0, 5),
    dash('300022', 'AMANDA VIVANCO', '8ANOV', 1290, 50, 50, 0, 5),
    dash('400332', 'LEVI HEITOR KONDAGESKI', '6º ANO M', 1293, 0, 0, 0, 5),
    dash('0400339', 'PEDRO AUGUSTO RAVANEDA ROCHA', '6ANOM', 1293, 0, 0, 0, 5),
    dash('400343', 'BERNARDO FERREIRA LITTIERE', '1SERIEAM', 1523, 0, 0, 0, 5, {status: 0}),
    dash('400352', 'LARISSA SCHIRMER DA SILVA', '6ANOM', 1293, 640, 0, 0, 5, {arquivado: 1}),
    dash('400354', 'LIVIA DE CARVALHO VELOZO', '6ANOM', 1293, 590, 0, 0, 5),
    dash('400356', 'LARA MURA LUGARINI', '1SERIEAM', 1523, 0, 0, 0, 5),
    dash('500001', 'ALUNO SÓ NO DASH', '6ANOM', 1293, 0, 0, 0, 5),
    dash('NOV-9', 'ALUNO NOVO SEM CONTRATO', '6ANOM', 1293, 0, 0, 0, 5, {novo: true}),
    dash('500002', 'PENDENTE SEM CONTRATO', '6ANOM', 1293, 0, 0, 0, 5, {status: 0}),
    dash('500003', 'ARQUIVADO SEM CONTRATO', '6ANOM', 1293, 0, 0, 0, 5, {arquivado: 1, status: 0}),
];

const {rows, totals} = compare(totvs, alunos);
const by = ra => rows.filter(row => row.ra === ra);
let checks = 0;
const check = (value, label) => { assert.ok(value, label); checks++; console.log('OK ' + label); };

check(by('203279')[0].situacao === 'divergente' && by('203279')[0].diffs.join() === 'vencimento', 'vencimento 30 no RM × dia 05 no dash é divergente; turma "2ª Série B M" = "2SERIEBM"');
check(by('300022')[0].situacao === 'divergente' && by('300022')[0].diffs.join() === 'valor_base,valor_final', 'base 1290 × 1293 e final 1087 × 1090 divergem; incond 50 + indic 50 = 100 confere');
check(by('400332')[0].situacao === 'ok', 'aluno igual nos dois sistemas é conferido ("6º ANO M" = "6ANOM")');
check(rows.some(row => row.dash?.ra === '0400339' && row.situacao === 'ok'), 'RA com zero à esquerda no dash encontra o RA do RM');
check(by('400343')[0].situacao === 'divergente' && by('400343')[0].diffs[0] === 'status', 'pendente no dash com contrato no RM aponta divergência de status');
check(by('400352')[0].situacao === 'arquivado', 'desistência arquivada com contrato no RM é sinalizada');
check(by('400354').length === 2 && by('400354').every(row => row.situacao === 'duplicado'), 'RA repetido na consulta do RM é sinalizado');
check(by('999999')[0].situacao === 'so_totvs', 'RA inexistente no dash aparece como Só no TOTVS');
check(by('400356')[0].diffs.includes('valor_base'), 'valor vazio no RM conta como divergência');
check(by('500001')[0].situacao === 'so_dash' && by('NOV-9')[0].situacao === 'so_dash', 'rematriculado e aluno novo sem contrato aparecem como Só no dash');
check(by('500002')[0].situacao === 'pendente', 'pendente sem contrato não é tratado como problema');
check(!by('500003').length, 'arquivado sem contrato no RM fica fora da conferência');
check(totals.rm === 10 && totals.ok === 2 && totals.divergente === 4 && totals.duplicado === 2 && totals.so_totvs === 1 && totals.so_dash === 2 && totals.arquivado === 1 && totals.pendente === 1, 'totais por situação');
check(rows[0].situacao === 'divergente', 'problemas aparecem primeiro');
console.log(checks + ' verificações');
