<?php

namespace App\Http\Controllers\Pos;

use App\Models\Unit;
use App\Models\Product;
use App\Models\Category;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class PurchaseController extends Controller implements HasMiddleware
{

    public static function middleware(): array{

        return [

            new Middleware('permission:manage.purchase.menu', only: ['PurchaseAll']),
            new Middleware('permission:all.purchase.add', only: ['PurchaseAdd']),
            new Middleware('permission:all.purchase.add', only: ['PurchaseStore']),
            new Middleware('permission:all.purchase.list', only: ['PurchaseAll']),
            new Middleware('permission:all.purchase.delete', only: ['PurchaseDelete']),

            // new Middleware('permission:all.purchase.submenu', only: ['ProductEdit']),
            // new Middleware('permission:approval.purchase.add', only: ['ProductEdit']),
            new Middleware('permission:approval.purchase.approve', only: ['PurchaseApprove']),
            new Middleware('permission:approval.purchase.list', only: ['PurchaseApprove']),
            new Middleware('permission:daily.purchase.report.list', only: ['DailyPurchaseReport']),
            new Middleware('permission:approval.purchase.submenu', only: ['PurchaseApprove']),
            new Middleware('permission:daily.purchase.report.submenu', only: ['DailyPurchaseReport']),

        ];

    }


    public function PurchaseAll()
    {

        $purchases = Purchase::orderBy('date', 'DESC')->orderBy('id', 'DESC')->get();

        return view('backend.purchase.purchase_all', compact('purchases'));

    }

    public function PurchaseAdd()
    {

        $supplier = Supplier::orderBy('name', 'ASC')->get();

        $unit = Unit::orderBy('name', 'ASC')->get();

        $category = Category::orderBy('name', 'ASC')->get();

        return view('backend.purchase.purchase_add', compact('supplier', 'unit', 'category'));

    }

    public function PurchaseStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|array|min:1',
            'date.*' => 'required|date',
            'purchase_no' => 'required|array|min:1',
            'purchase_no.*' => 'required|string|max:255',
            'supplier_id' => 'required|array|min:1',
            'supplier_id.*' => 'required|integer|min:1',
            'category_id' => 'required|array|min:1',
            'category_id.*' => 'required|integer|min:1',
            'product_id' => 'required|array|min:1',
            'product_id.*' => 'required|integer|min:1',
            'buying_qty' => 'required|array|min:1',
            'buying_qty.*' => 'required|numeric|gt:0',
            'unit_price' => 'required|array|min:1',
            'unit_price.*' => 'required|numeric|gte:0',
            'buying_price' => 'required|array|min:1',
            'buying_price.*' => 'required|numeric|gte:0',
            'description' => 'required|array|min:1',
            'description.*' => 'nullable|string',
        ]);

        $validator->after(function ($validator) use ($request): void {
            $categoryIds = $request->input('category_id');
            if (! is_array($categoryIds)) {
                return;
            }

            $lineCount = count($categoryIds);
            foreach (['date', 'purchase_no', 'supplier_id', 'product_id', 'buying_qty', 'unit_price', 'buying_price', 'description'] as $field) {
                $values = $request->input($field);
                if (! is_array($values) || count($values) !== $lineCount) {
                    $validator->errors()->add($field, 'Every purchase line must include this value.');
                }
            }
        });

        $validated = $validator->validate();
        $lineCount = count($validated['category_id']);

        DB::transaction(function () use ($validated, $lineCount, $request): void {
            for ($i = 0; $i < $lineCount; $i++) {
                $purchase = new Purchase();
                $purchase->date = $validated['date'][$i];
                $purchase->purchase_no = $validated['purchase_no'][$i];
                $purchase->supplier_id = $validated['supplier_id'][$i];
                $purchase->category_id = $validated['category_id'][$i];
                $purchase->product_id = $validated['product_id'][$i];
                $purchase->buying_qty = $validated['buying_qty'][$i];
                $purchase->unit_price = $validated['unit_price'][$i];
                $purchase->buying_price = $validated['buying_price'][$i];
                $purchase->description = $validated['description'][$i];
                $purchase->created_by = $request->user()->id;
                $purchase->status = 0;
                $purchase->save();
            }
        });

        $notification = array(
            'message' => 'Purchase Added Successfully',
            'alert-type' => 'success',
        );

        return redirect()->route('purchase.all')->with($notification);

    } // todo: end method

    public function PurchaseDelete($id){

        Purchase::findOrFail($id)->delete();

        $notification = array(
            'message' => 'Purchase Item Deleted Successfully',
            'alert-type' => 'success',
        );

        return redirect()->back()->with($notification);

    }

    public function PurchasePending(){

        $purchases = Purchase::orderBy('date','DESC')->orderBy('id','DESC')->where('status','0')->get();

        return view('backend.purchase.purchase_pending',compact('purchases'));

    }

    public function PurchaseApprove($id){

        $purchase = Purchase::findOrFail($id);

        $product = Product::where('id',$purchase->product_id)->first();

        $purchase_qty = ((float)($purchase->buying_qty)) + ((float)($product->quantity));

        $product->quantity = $purchase_qty;

        if($product->save()){
            Purchase::findOrFail($id)->update([
                'status' => '1'
            ]);

            $notification = array(
                'message' => 'Purchase Status Approved Successfully',
                'alert-type' => 'success',
            );

            return redirect()->route('purchase.all')->with($notification);

        }

    }

    public function DailyPurchaseReport(){

        return view('backend.purchase.daily_purchase_report');

    }

    public function DailyPurchasePdf(Request $request){

        $sdate = date('Y-m-d',strtotime($request->start_date));

        $edate = date('Y-m-d',strtotime($request->end_date));

        $purchase = Purchase::whereBetween('date',[$sdate, $edate])->where('status',1)->get();

        $start_date = date('Y-m-d',strtotime($request->start_date));

        $end_date = date('Y-m-d',strtotime($request->end_date));

        return view('backend.pdf.daily_purchase_report_pdf',compact('purchase','start_date','end_date'));

    }

}
