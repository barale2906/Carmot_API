<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\MenuResponseResource;
use Illuminate\Http\Request;

/**
 * Controlador para la construcción dinámica del menú de navegación.
 *
 * Genera el árbol de menú personalizado según los permisos del usuario
 * autenticado. Cada módulo (Configuración, CRM, Académico, Financiero,
 * Inventario) y sus submenús son incluidos solo cuando el usuario posee
 * al menos uno de los permisos asociados.
 */
class MenuController extends Controller
{
    /**
     * Protege todas las rutas con autenticación Sanctum.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /**
     * Obtiene el menú de navegación según los permisos del usuario.
     */
    public function index(Request $request): MenuResponseResource
    {
        $user = $request->user();
        $menu = [];

        // Dashboard - siempre visible para usuarios autenticados
        $menu[] = [
            'id' => 'dashboard',
            'title' => 'Dashboard',
            'icon' => 'dashboard',
            'route' => '/dashboard',
            'children' => [],
        ];

        // Configuración - módulo con varios submenús
        if ($this->hasAnyPermission($user, ['co_users', 'co_roles', 'co_poblaciones', 'co_sedes', 'co_eps', 'co_bancos', 'co_institutos', 'co_cuentasBancarias', 'co_diasNoLaborables'])) {
            $configChildren = [];

            // Usuarios
            if ($user->can('co_users')) {
                $configChildren[] = [
                    'id' => 'configuracion-usuarios',
                    'title' => 'Usuarios',
                    'icon' => 'people',
                    'route' => '/configuracion/usuarios',
                    'permission' => 'co_users',
                ];
            }

            // Roles y permisos
            // co_roles_permisos no existía: la opción nunca aparecía (B48)
            if ($user->can('co_roles')) {
                $configChildren[] = [
                    'id' => 'configuracion-roles-permisos',
                    'title' => 'Roles y permisos',
                    'icon' => 'security',
                    'route' => '/configuracion/roles',
                    'permission' => 'co_roles',
                ];
            }

            // Poblaciones
            if ($user->can('co_poblaciones')) {
                $configChildren[] = [
                    'id' => 'configuracion-poblaciones',
                    'title' => 'Poblaciones',
                    'icon' => 'groups',
                    'route' => '/configuracion/poblaciones',
                    'permission' => 'co_poblaciones',
                ];
            }

            // Sedes
            if ($user->can('co_sedes')) {
                $configChildren[] = [
                    'id' => 'configuracion-sedes',
                    'title' => 'Sedes',
                    'icon' => 'location_city',
                    'route' => '/configuracion/sedes',
                    'permission' => 'co_sedes',
                ];
            }

            // EPS
            if ($user->can('co_eps')) {
                $configChildren[] = [
                    'id' => 'configuracion-eps',
                    'title' => 'EPS',
                    'icon' => 'assignment_ind',
                    'route' => '/configuracion/eps',
                    'permission' => 'co_eps',
                ];
            }

            // Catálogo de bancos
            if ($user->can('co_bancos')) {
                $configChildren[] = [
                    'id' => 'configuracion-bancos',
                    'title' => 'Bancos',
                    'icon' => 'account_balance',
                    'route' => '/configuracion/bancos',
                    'permission' => 'co_bancos',
                ];
            }

            // Datos institucionales que se imprimen en los documentos legales
            if ($user->can('co_institutos')) {
                $configChildren[] = [
                    'id' => 'configuracion-instituto',
                    'title' => 'Instituto',
                    'icon' => 'domain',
                    'route' => '/configuracion/instituto',
                    'permission' => 'co_institutos',
                ];
            }

            // Cuentas bancarias del instituto (destino de las transferencias, por sede o ciudad)
            if ($user->can('co_cuentasBancarias')) {
                $configChildren[] = [
                    'id' => 'configuracion-cuentas-bancarias',
                    'title' => 'Cuentas bancarias',
                    'icon' => 'payments',
                    'route' => '/configuracion/cuentas-bancarias',
                    'permission' => 'co_cuentasBancarias',
                ];
            }

            // Calendario laboral (días no laborables: festivos, vacaciones, cierres)
            if ($user->can('co_diasNoLaborables')) {
                $configChildren[] = [
                    'id' => 'configuracion-calendario-laboral',
                    'title' => 'Días no laborables',
                    'icon' => 'event_busy',
                    'route' => '/configuracion/dias-no-laborables',
                    'permission' => 'co_diasNoLaborables',
                ];
            }

            if (! empty($configChildren)) {
                $menu[] = [
                    'id' => 'configuracion',
                    'title' => 'Configuración',
                    'icon' => 'settings',
                    'route' => '/configuracion',
                    'children' => $configChildren,
                ];
            }
        }

        // CRM - módulo con varios submenús
        if ($this->hasAnyPermission($user, ['crm_referidos', 'crm_seguimientos', 'crm_agendas'])) {
            $crmChildren = [];

            // Leads (referidos)
            if ($user->can('crm_referidos')) {
                $crmChildren[] = [
                    'id' => 'crm-referidos',
                    'title' => 'Leads',
                    'icon' => 'people',
                    'route' => '/crm/referidos',
                    'permission' => 'crm_referidos',
                ];
            }

            // Seguimientos
            if ($user->can('crm_seguimientos')) {
                $crmChildren[] = [
                    'id' => 'crm-seguimientos',
                    'title' => 'Seguimientos',
                    'icon' => 'track_changes',
                    'route' => '/crm/seguimientos',
                    'permission' => 'crm_seguimientos',
                ];
            }

            // Agendas
            if ($user->can('crm_agendas')) {
                $crmChildren[] = [
                    'id' => 'crm-agendas',
                    'title' => 'Agendas',
                    'icon' => 'calendar_today',
                    'route' => '/crm/agendas',
                    'permission' => 'crm_agendas',
                ];
            }

            if (! empty($crmChildren)) {
                $menu[] = [
                    'id' => 'crm',
                    'title' => 'CRM',
                    'icon' => 'contacts',
                    'route' => '/crm',
                    'children' => $crmChildren,
                ];
            }
        }

        // Activos fijos - inventario de equipos, herramientas y mobiliario por sede y área
        if ($this->hasAnyPermission($user, ['act_activos', 'act_categorias', 'act_activoRecibir'])) {
            $activosChildren = [];

            if ($user->can('act_activos')) {
                $activosChildren[] = [
                    'id' => 'activos-inventario',
                    'title' => 'Inventario de activos',
                    'icon' => 'activos',
                    'route' => '/activos',
                    'permission' => 'act_activos',
                ];
            }

            if ($this->hasAnyPermission($user, ['act_activos', 'act_activoRecibir'])) {
                $activosChildren[] = [
                    'id' => 'activos-traslados',
                    'title' => 'Traslados',
                    'icon' => 'swap_horiz',
                    'route' => '/activos/traslados',
                    'permission' => 'act_activos|act_activoRecibir',
                ];
            }

            if ($user->can('act_categorias')) {
                $activosChildren[] = [
                    'id' => 'activos-categorias',
                    'title' => 'Categorías',
                    'icon' => 'list_alt',
                    'route' => '/activos/categorias',
                    'permission' => 'act_categorias',
                ];
            }

            $menu[] = [
                'id' => 'activos',
                'title' => 'Activos',
                'icon' => 'activos',
                'route' => '/activos',
                'children' => $activosChildren,
            ];
        }

        // Traslados de estudiantes - cambio de programación, de curso o de sede, y seguimiento de nivelaciones
        if ($this->hasAnyPermission($user, ['tra_traslados', 'tra_trasladoNivelacion'])) {
            $trasladosChildren = [];

            if ($user->can('tra_traslados')) {
                $trasladosChildren[] = [
                    'id' => 'traslados-historial',
                    'title' => 'Traslados',
                    'icon' => 'swap_horiz',
                    'route' => '/traslados',
                    'permission' => 'tra_traslados',
                ];
            }

            if ($user->can('tra_trasladoNivelacion')) {
                $trasladosChildren[] = [
                    'id' => 'traslados-nivelaciones',
                    'title' => 'Nivelaciones pendientes',
                    'icon' => 'rule',
                    'route' => '/traslados/nivelaciones',
                    'permission' => 'tra_trasladoNivelacion',
                ];
            }

            $menu[] = [
                'id' => 'traslados',
                'title' => 'Traslados',
                'icon' => 'swap_horiz',
                'route' => '/traslados',
                'children' => $trasladosChildren,
            ];
        }

        // Académico - módulo con submenús según la estructura requerida
        if ($this->hasAnyPermission($user, [
            'aca_programas', 'aca_programaciones', 'aca_matriculas', 'aca_cursos',
            'aca_documentos', 'aca_docPlantillas', 'aca_docTipos', 'aca_docFirmantes', 'aca_asistencias', 'aca_notas', 'ac_biblioteca',
        ])) {
            $academicoChildren = [];

            // Gestión de programas
            if ($user->can('aca_programas')) {
                $academicoChildren[] = [
                    'id' => 'academico-programas',
                    'title' => 'Gestión de programas',
                    'icon' => 'schema',
                    'route' => '/academico/programas',
                    'permission' => 'aca_programas',
                ];
            }

            // Programaciones
            if ($user->can('aca_programaciones')) {
                $academicoChildren[] = [
                    'id' => 'academico-programaciones',
                    'title' => 'Programaciones',
                    'icon' => 'event_note',
                    'route' => '/academico/programaciones',
                    'permission' => 'aca_programaciones',
                ];
            }

            // Matrículas
            if ($user->can('aca_matriculas')) {
                $academicoChildren[] = [
                    'id' => 'academico-matriculas',
                    'title' => 'Matrículas',
                    'icon' => 'assignment_ind',
                    'route' => '/academico/matriculas',
                    'permission' => 'aca_matriculas',
                ];
            }

            // Asistencia y Calificaciones son pantallas de trabajo del personal: el alumno
            // tiene los permisos de consulta para ver lo suyo, pero no estas opciones.
            $esPersonal = ! $user->esSoloEstudiante();

            // Asistencia
            if ($esPersonal && $user->can('aca_asistencias')) {
                $academicoChildren[] = [
                    'id' => 'academico-asistencia',
                    'title' => 'Asistencia',
                    'icon' => 'check',
                    'route' => '/academico/asistencia',
                    'permission' => 'aca_asistencias',
                ];
            }

            // Calificaciones (planilla de notas y esquemas)
            if ($esPersonal && $user->can('aca_notas')) {
                $academicoChildren[] = [
                    'id' => 'academico-calificaciones',
                    'title' => 'Calificaciones',
                    'icon' => 'school',
                    'route' => '/academico/calificaciones',
                    'permission' => 'aca_notas',
                ];
            }

            // Gestión de cursos
            if ($user->can('aca_cursos')) {
                $academicoChildren[] = [
                    'id' => 'academico-cursos',
                    'title' => 'Gestión de cursos',
                    'icon' => 'school',
                    'route' => '/academico/cursos',
                    'permission' => 'aca_cursos',
                ];
            }

            // Biblioteca directa para quien la consulta sin gestionar cursos (p. ej. el profesor, B43)
            if (! $user->can('aca_cursos') && $user->can('ac_biblioteca')) {
                $academicoChildren[] = [
                    'id' => 'academico-biblioteca',
                    'title' => 'Biblioteca',
                    'icon' => 'book',
                    'route' => '/academico/cursos/biblioteca',
                    'permission' => 'ac_biblioteca',
                ];
            }

            // Documentación: documentos emitidos, plantillas versionadas y tipos
            if ($this->hasAnyPermission($user, ['aca_documentos', 'aca_docPlantillas', 'aca_docTipos', 'aca_docFirmantes'])) {
                $academicoChildren[] = [
                    'id' => 'academico-documentacion',
                    'title' => 'Documentación',
                    'icon' => 'description',
                    'route' => '/academico/documentacion',
                ];
            }

            if (! empty($academicoChildren)) {
                $menu[] = [
                    'id' => 'academico',
                    'title' => 'Académico',
                    'icon' => 'book',
                    'route' => '/academico',
                    'children' => $academicoChildren,
                ];
            }
        }

        // Financiero - módulo con 4 sub-dropdowns: Listas de precios, Recibos de pago, Libro diario, Cartera
        if ($this->hasAnyPermission($user, [
            'fin_lp_tipos_producto', 'fin_lp_productos', 'fin_lp_listas_precios',
            'fin_conceptos_pago', 'fin_descuentos', 'fin_recibos_pago',
            'fin_reciboPagoAprobar', 'fin_carteras',
            'fin_ldTurnoCaja', 'fin_ldTurnos', 'fin_ldCierreAprobar', 'fin_libroDiario', 'fin_ldCatalogos',
        ])) {
            $financieroChildren = [];

            // Sub-dropdown: Listas de precios
            $listasChildren = [];

            if ($user->can('fin_lp_tipos_producto')) {
                $listasChildren[] = [
                    'id' => 'financiero-tipos-producto',
                    'title' => 'Tipos de producto',
                    'icon' => 'category',
                    'route' => '/financiero/tipos-producto',
                    'permission' => 'fin_lp_tipos_producto',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_lp_productos')) {
                $listasChildren[] = [
                    'id' => 'financiero-productos',
                    'title' => 'Productos',
                    'icon' => 'inventory_2',
                    'route' => '/financiero/productos',
                    'permission' => 'fin_lp_productos',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_lp_listas_precios')) {
                $listasChildren[] = [
                    'id' => 'financiero-listas-precios',
                    'title' => 'Listas de precios',
                    'icon' => 'list_alt',
                    'route' => '/financiero/listas-precios',
                    'permission' => 'fin_lp_listas_precios',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_conceptos_pago')) {
                $listasChildren[] = [
                    'id' => 'financiero-conceptos-pago',
                    'title' => 'Conceptos de pago',
                    'icon' => 'payments',
                    'route' => '/financiero/conceptos-pago',
                    'permission' => 'fin_conceptos_pago',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_descuentos')) {
                $listasChildren[] = [
                    'id' => 'financiero-descuentos',
                    'title' => 'Descuentos',
                    'icon' => 'local_offer',
                    'route' => '/financiero/descuentos',
                    'permission' => 'fin_descuentos',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if (! empty($listasChildren)) {
                $financieroChildren[] = [
                    'id' => 'financiero-grupo-listas',
                    'title' => 'Listas de precios',
                    'icon' => 'price_change',
                    'route' => '#financiero-listas',
                    'children' => $listasChildren,
                    'disabled' => false,
                ];
            }

            // Sub-dropdown: Recibos de pago
            $recibosChildren = [];

            if ($user->can('fin_recibos_pago')) {
                $recibosChildren[] = [
                    'id' => 'financiero-recibos-pago',
                    'title' => 'Listado de recibos',
                    'icon' => 'receipt',
                    'route' => '/financiero/recibos-pago',
                    'permission' => 'fin_recibos_pago',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_reciboPagoAprobar')) {
                $recibosChildren[] = [
                    'id' => 'financiero-transferencias-pendientes',
                    'title' => 'Transferencias pendientes',
                    'icon' => 'swap_horiz',
                    'route' => '/financiero/transferencias-pendientes',
                    'permission' => 'fin_reciboPagoAprobar',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if (! empty($recibosChildren)) {
                $financieroChildren[] = [
                    'id' => 'financiero-grupo-recibos',
                    'title' => 'Recibos de pago',
                    'icon' => 'receipt_long',
                    'route' => '#financiero-recibos',
                    'children' => $recibosChildren,
                    'disabled' => false,
                ];
            }

            // Sub-dropdown: Libro diario (turnos de caja, movimientos, consignaciones)
            $libroChildren = [];

            if ($user->can('fin_ldTurnoCaja')) {
                $libroChildren[] = [
                    'id' => 'financiero-caja',
                    'title' => 'Mi caja',
                    'icon' => 'payments',
                    'route' => '/financiero/caja',
                    'permission' => 'fin_ldTurnoCaja',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_libroDiario')) {
                $libroChildren[] = [
                    'id' => 'financiero-libro-diario',
                    'title' => 'Libro diario',
                    'icon' => 'book',
                    'route' => '/financiero/libro-diario',
                    'permission' => 'fin_libroDiario',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_ldTurnoCaja') || $user->can('fin_ldTurnos') || $user->can('fin_ldCierreAprobar')) {
                $libroChildren[] = [
                    'id' => 'financiero-turnos-caja',
                    'title' => 'Turnos de caja',
                    'icon' => 'event_note',
                    'route' => '/financiero/turnos-caja',
                    'permission' => 'fin_ldTurnoCaja|fin_ldTurnos|fin_ldCierreAprobar',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_ldCatalogos')) {
                $libroChildren[] = [
                    'id' => 'financiero-libro-diario-catalogos',
                    'title' => 'Tipos e impuestos',
                    'icon' => 'list_alt',
                    'route' => '/financiero/libro-diario-catalogos',
                    'permission' => 'fin_ldCatalogos',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if (! empty($libroChildren)) {
                $financieroChildren[] = [
                    'id' => 'financiero-grupo-libro-diario',
                    'title' => 'Libro diario',
                    'icon' => 'book',
                    'route' => '#financiero-libro-diario',
                    'children' => $libroChildren,
                    'disabled' => false,
                ];
            }

            // Sub-dropdown: Cartera
            $carteraChildren = [];

            if ($user->can('fin_carteras')) {
                $carteraChildren[] = [
                    'id' => 'financiero-cartera',
                    'title' => 'Listado de cartera',
                    'icon' => 'account_balance_wallet',
                    'route' => '/financiero/cartera',
                    'permission' => 'fin_carteras',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if ($user->can('fin_prorrogasPago')) {
                $carteraChildren[] = [
                    'id' => 'financiero-prorrogas-pago',
                    'title' => 'Plazos de pago acordados',
                    'icon' => 'calendar_today',
                    'route' => '/financiero/prorrogas-pago',
                    'permission' => 'fin_prorrogasPago',
                    'children' => [],
                    'disabled' => false,
                ];
            }

            if (! empty($carteraChildren)) {
                $financieroChildren[] = [
                    'id' => 'financiero-grupo-cartera',
                    'title' => 'Cartera',
                    'icon' => 'savings',
                    'route' => '#financiero-cartera',
                    'children' => $carteraChildren,
                    'disabled' => false,
                ];
            }

            if (! empty($financieroChildren)) {
                $menu[] = [
                    'id' => 'financiero',
                    'title' => 'Financiero',
                    'icon' => 'account_balance',
                    'route' => '/financiero',
                    'children' => $financieroChildren,
                    'disabled' => false,
                ];
            }
        }

        // Inventario - módulo con 6 grupos: catálogos, stock/movimientos, ventas/entregas, facturación, OC, solicitudes de compra
        $allInvPerms = [
            'inv_categorias', 'inv_unidades', 'inv_productos', 'inv_almacenes', 'inv_proveedores',
            'inv_stock', 'inv_movimientos', 'inv_precios',
            'inv_ventas', 'inv_pedidos', 'inv_entregas',
            'inv_oc', 'inv_solicitudes', 'inv_productosAlternos',
        ];
        if ($this->hasAnyPermission($user, $allInvPerms)) {
            $inventarioChildren = [];

            // ── Grupo: Catálogos ──────────────────────────────────────────────
            $catalogosChildren = [];
            if ($user->can('inv_categorias')) {
                $catalogosChildren[] = [
                    'id' => 'inv-categorias',
                    'title' => 'Categorías',
                    'icon' => 'label',
                    'route' => '/inventario/categorias',
                    'permission' => 'inv_categorias',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_unidades')) {
                $catalogosChildren[] = [
                    'id' => 'inv-unidades',
                    'title' => 'Unidades de medida',
                    'icon' => 'straighten',
                    'route' => '/inventario/unidades-medida',
                    'permission' => 'inv_unidades',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_productos')) {
                $catalogosChildren[] = [
                    'id' => 'inv-productos',
                    'title' => 'Productos',
                    'icon' => 'inventory_2',
                    'route' => '/inventario/productos',
                    'permission' => 'inv_productos',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_almacenes')) {
                $catalogosChildren[] = [
                    'id' => 'inv-almacenes',
                    'title' => 'Almacenes',
                    'icon' => 'warehouse',
                    'route' => '/inventario/almacenes',
                    'permission' => 'inv_almacenes',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_proveedores')) {
                $catalogosChildren[] = [
                    'id' => 'inv-proveedores',
                    'title' => 'Proveedores',
                    'icon' => 'local_shipping',
                    'route' => '/inventario/proveedores',
                    'permission' => 'inv_proveedores',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if (! empty($catalogosChildren)) {
                $inventarioChildren[] = [
                    'id' => 'inv-grupo-catalogos',
                    'title' => 'Catálogos',
                    'icon' => 'category',
                    'route' => '#inv-catalogos',
                    'children' => $catalogosChildren,
                    'disabled' => false,
                ];
            }

            // ── Grupo: Stock y movimientos ────────────────────────────────────
            $stockChildren = [];
            if ($user->can('inv_stock')) {
                $stockChildren[] = [
                    'id' => 'inv-stock',
                    'title' => 'Stock',
                    'icon' => 'inventory',
                    'route' => '/inventario/stock',
                    'permission' => 'inv_stock',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_movimientos')) {
                $stockChildren[] = [
                    'id' => 'inv-movimientos',
                    'title' => 'Movimientos',
                    'icon' => 'swap_vert',
                    'route' => '/inventario/movimientos',
                    'permission' => 'inv_movimientos',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_precios')) {
                $stockChildren[] = [
                    'id' => 'inv-precios',
                    'title' => 'Precios',
                    'icon' => 'sell',
                    'route' => '/inventario/precios',
                    'permission' => 'inv_precios',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if (! empty($stockChildren)) {
                $inventarioChildren[] = [
                    'id' => 'inv-grupo-stock',
                    'title' => 'Stock y movimientos',
                    'icon' => 'stacked_line_chart',
                    'route' => '#inv-stock',
                    'children' => $stockChildren,
                    'disabled' => false,
                ];
            }

            // ── Grupo: Ventas y entregas ──────────────────────────────────────
            $ventasChildren = [];
            if ($user->can('inv_ventas') || $user->can('inv_pedidos')) {
                $ventasChildren[] = [
                    'id' => 'inv-ventas',
                    'title' => 'Ventas',
                    'icon' => 'point_of_sale',
                    'route' => '/inventario/ventas',
                    'permission' => 'inv_ventas',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_entregas')) {
                $ventasChildren[] = [
                    'id' => 'inv-entregas',
                    'title' => 'Entregas',
                    'icon' => 'local_mall',
                    'route' => '/inventario/entregas',
                    'permission' => 'inv_entregas',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if (! empty($ventasChildren)) {
                $inventarioChildren[] = [
                    'id' => 'inv-grupo-ventas',
                    'title' => 'Ventas y entregas',
                    'icon' => 'shopping_cart',
                    'route' => '#inv-ventas',
                    'children' => $ventasChildren,
                    'disabled' => false,
                ];
            }

            // ── Grupo: Facturación ────────────────────────────────────────────
            // Los permisos son los de los endpoints financieros que consumen estas pantallas.
            $facturacionChildren = [];
            if ($user->can('fin_recibos_pago')) {
                $facturacionChildren[] = [
                    'id' => 'inv-recibos-pago',
                    'title' => 'Recibos de pago',
                    'icon' => 'receipt',
                    'route' => '/inventario/recibos-pago',
                    'permission' => 'fin_recibos_pago',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('fin_reciboPagoAprobar')) {
                $facturacionChildren[] = [
                    'id' => 'inv-transferencias',
                    'title' => 'Transferencias',
                    'icon' => 'account_balance',
                    'route' => '/inventario/transferencias',
                    'permission' => 'fin_reciboPagoAprobar',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if (! empty($facturacionChildren)) {
                $inventarioChildren[] = [
                    'id' => 'inv-grupo-facturacion',
                    'title' => 'Facturación',
                    'icon' => 'payments',
                    'route' => '#inv-facturacion',
                    'children' => $facturacionChildren,
                    'disabled' => false,
                ];
            }

            // ── Grupo: Órdenes de compra ──────────────────────────────────────
            if ($user->can('inv_oc')) {
                $inventarioChildren[] = [
                    'id' => 'inv-grupo-oc',
                    'title' => 'Órdenes de compra',
                    'icon' => 'request_quote',
                    'route' => '#inv-oc',
                    'children' => [
                        [
                            'id' => 'inv-ordenes-compra',
                            'title' => 'Órdenes de compra',
                            'icon' => 'receipt_long',
                            'route' => '/inventario/ordenes-compra',
                            'permission' => 'inv_oc',
                            'children' => [],
                            'disabled' => false,
                        ],
                    ],
                    'disabled' => false,
                ];
            }

            // ── Grupo: Solicitudes de compra ──────────────────────────────────
            $solicitudesChildren = [];
            if ($user->can('inv_solicitudes')) {
                $solicitudesChildren[] = [
                    'id' => 'inv-solicitudes-compra',
                    'title' => 'Solicitudes de compra',
                    'icon' => 'shopping_cart_checkout',
                    'route' => '/inventario/solicitudes-compra',
                    'permission' => 'inv_solicitudes',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if ($user->can('inv_productosAlternos')) {
                $solicitudesChildren[] = [
                    'id' => 'inv-productos-alternos',
                    'title' => 'Productos alternos',
                    'icon' => 'inventory_2',
                    'route' => '/inventario/productos-alternos',
                    'permission' => 'inv_productosAlternos',
                    'children' => [],
                    'disabled' => false,
                ];
            }
            if (! empty($solicitudesChildren)) {
                $inventarioChildren[] = [
                    'id' => 'inv-grupo-solicitudes',
                    'title' => 'Solicitudes de compra',
                    'icon' => 'playlist_add_check',
                    'route' => '#inv-solicitudes',
                    'children' => $solicitudesChildren,
                    'disabled' => false,
                ];
            }

            if (! empty($inventarioChildren)) {
                $menu[] = [
                    'id' => 'inventario',
                    'title' => 'Inventario',
                    'icon' => 'warehouse',
                    'route' => '/inventario',
                    'children' => $inventarioChildren,
                    'disabled' => false,
                ];
            }
        }

        return new MenuResponseResource($menu);
    }

    /**
     * Verifica si el usuario tiene al menos uno de los permisos especificados.
     *
     * @param  \App\Models\User  $user
     */
    private function hasAnyPermission($user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
