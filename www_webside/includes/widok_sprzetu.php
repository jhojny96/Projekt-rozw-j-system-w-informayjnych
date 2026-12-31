<?php
declare(strict_types=1);

function getEquipmentImageMap(): array
{
    return [
    'zlewka'    => './img/sprzet/zlewka.png',
    'kolba plaskodenna' => './img/sprzet/kolbaplaskodenna.png',
    'kolba kulista' => './img/sprzet/kolbakulista.png',
    'kolba stozkowa' => './img/sprzet/kolbastozkowa.png',
    'kolba destylacyjna' => './img/sprzet/kolbadestylacyjna.png',
    'kolba miarowa' => './img/sprzet/kolbamiarowa.png',
    'cylinder miarowy' => './img/sprzet/cylindermiarowy.png',
    'pipeta' => './img/sprzet/pipeta.png',
    'termometr' => './img/sprzet/termometr.png',
    'biureta' => './img/sprzet/biureta.png',
    'krystalizator' => './img/sprzet/krystalizator.png',
    'szalka petriego' => './img/sprzet/szalkapetriego.png',
    'szkielko zegarkowe' => './img/sprzet/szkielkozegarkowe.png',
    'bagietka szklana' => './img/sprzet/bagietkaszklana.png',
    'chlodnica' => './img/sprzet/chlodnica.png',
    'parownica' => './img/sprzet/parownica.png',
    'lejek filtracyjny' => './img/sprzet/lejekfiltracyjny.png',
    'rozdzielacz' => './img/sprzet/rozdzielacz.png',
    'probowka'  => './img/sprzet/probowka.png',
    'szczypce metalowe' => './img/sprzet/szczypcemetalowe.png',
    'mozdzierz z tluczkiem' => './img/sprzet/mozdzierzztluczkiem.png',
    'palnik gazowy' => './img/sprzet/palnikgazowy.png',
    'trojnog' => './img/sprzet/trojnog.png',
    'statyw laboratoryjny' => './img/sprzet/statywlaboratoryjny.png',
    'statyw do probowek' => './img/sprzet/statywdoprobowek.png',
    ];
}

function resolveEquipmentImage(string $typeName, string $fallback = './img/sprzet/default.png'): string
{
    $normalized = mb_strtolower(trim($typeName), 'UTF-8');
    $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
    $normalized = strtr($normalized, [
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
        'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
    ]);

    $map = getEquipmentImageMap();
    return $map[$normalized] ?? $fallback;
}

function getEquipmentTileState(int $status, int $reserved): array
{
    if ($status === 1) {
        return ['class' => 'eq-tile--repair', 'label' => 'W naprawie', 'mode' => 'repair'];
    }
    if ($reserved === 1) {
        return ['class' => 'eq-tile--reserved', 'label' => 'Aktywna rezerwacja na dziś', 'mode' => 'reserve'];
    }
    return ['class' => 'eq-tile--available', 'label' => 'Dostępny', 'mode' => 'reserve'];
}