<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\BasicController;
use App\Models\Sale;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use SoDe\Extend\Response;

class SaleController extends BasicController
{
    public $model = Sale::class;
    public $prefix4filter = 'sales';
    public $with4get = ['status', 'formula', 'details', 'renewal', 'bundle', 'coupon'];

    protected function findOwnedSale(string $id): ?Sale
    {
        return Sale::where('id', $id)
            ->where(function ($query) {
                $query->where('user_id', Auth::id())
                    ->orWhere('email', Auth::user()->email);
            })
            ->first();
    }

    public function get(Request $request, string $id)
    {
        $response = Response::simpleTryCatch(function () use ($id) {
            $sale = $this->findOwnedSale($id);
            if (!$sale) {
                throw new Exception('El pedido que buscas no existe o no tienes permiso.');
            }
            return $sale->load($this->with4get);
        });
        return response($response->toArray(), $response->status);
    }

    public function delete(Request $request, string $id)
    {
        $response = Response::simpleTryCatch(function () use ($id) {
            $sale = $this->findOwnedSale($id);
            if (!$sale) {
                throw new Exception('El pedido que buscas no existe o no tienes permiso.');
            }
            $sale->update(['status' => false]);
        });
        return response($response->toArray(), $response->status);
    }

    public function setPaginationInstance(string $model)
    {
        return $model::select('sales.*')
            ->with('status', 'formula', 'bundle')
            ->join('statuses AS status', 'status.id', 'sales.status_id')
            ->where(function ($query) {
                $query->where('email', Auth::user()->email)
                    ->orWhere('user_id', Auth::user()->id);
            });
    }
}
