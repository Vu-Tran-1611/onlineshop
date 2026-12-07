<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Chat;
use App\Models\FlashSell;
use App\Models\FlashSellItem;
use App\Models\Product;
use App\Models\ShopProfile;
use App\Models\Slider;
use App\Services\Chat\DemoAnswerCache;
use App\Models\SubCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use App\Services\Ai\ProductRestockService;
use App\Services\RecommendationSectionService;
use Illuminate\Support\Facades\Log;
use App\Jobs\StoreProductInteractionJob;
use App\Models\UserProductInteraction;
use App\Models\KnowledgeBaseDocument;
use App\Services\Search\ProductSearchIndex;
class HomeController extends Controller
{
    // Weight of meaning vs keywords in the search bar
    private const SEARCH_SEMANTIC_RATIO = 0.3;

    // Lower cutoff than the chatbot: people type full phrases with filler words here
    private const SEARCH_SCORE_THRESHOLD = 0.15;

    public function home()
    {
        $sliders = Cache::remember('sliders', 60 * 60, function () {
            return Slider::where("status", 1)->get();
        });
        $categoryBanners = Cache::remember('category_banners', 60 * 60, function () {
            return Category::where("banner", "!=", null)
                ->where("status", 1)
                ->get()->take(6);
        });

        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories',function($query){
                $query->where("status", 1);
            })->get()->take(20);
        });

        $hotCategories = Cache::remember('hot_categories', 60 * 60, function () {
            return Category::get()->take(6);
        });
        $brands = Cache::remember('brands', 60 * 60, function () {
            return Brand::where("status", 1)->where("is_featured", 1)->get()->take(24);
        });
        $featuredProducts = Cache::remember('featured_products', 60 * 60, function () {
            return Product::where("product_type", "featured")
                ->where("status", 1)
                ->where("is_approved", 1)
                ->get()->take(20);
        });
        $topProducts = Cache::remember('top_products', 60 * 60, function () {
            return Product::where("product_type", "top")
                ->where("status", 1)
                ->where("is_approved", 1)
                ->get()->take(20);
        });
        $newProducts = Cache::remember('new_products', 60 * 60, function () {
            return Product::where("product_type", "new_arrival")
                ->where("status", 1)
                ->where("is_approved", 1)
                ->get()->take(20);
        });
        $bestProducts = Cache::remember('best_products', 60 * 60, function () {
            return Product::where("product_type", "best")
                ->where("status", 1)
                ->where("is_approved", 1)
                ->get()->take(20);
        });


        $flashSellProducts = FlashSellItem::with("product")->orderBy("created_at","desc")->get();
        $flashSellEndDate = FlashSell::first();
        // Personalized recommendations load after the page renders (RecommendationController::home)
        $loadTwoTower = app(RecommendationSectionService::class)
            ->hasInteractions(Auth::id(), RecommendationSectionService::TWO_TOWER);

        return view(
            "frontend.pages.home",
            compact(
                "sliders",
                "categoryBanners",
                "categories",
                "hotCategories",
                "brands",
                "topProducts",
                "newProducts",
                "flashSellProducts",
                "featuredProducts",
                "bestProducts",
                "flashSellEndDate",
                "loadTwoTower"
            )
        );
    }


    // return product page
    // {product?}/{type?}/{subcategory?}/{category?}/{brand?}/{vendor?}
    public function product(Request $request)
    {

        $allCategories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories',function($query){
                $query->where("status", 1);
            })->get()->take(20);
        });



        // Product Detail
        $product = Product::where("slug", $request->product)->first();
        if ($product) {
            // Store user interaction with the product
            if (Auth::check()) {
                StoreProductInteractionJob::dispatch(Auth::id(), $product->id, UserProductInteraction::CLICK);
            }


            $shop = ShopProfile::findOrFail($product->shop_profile_id);

            $productsBelongsToShop =  Product::where("shop_profile_id", $shop->id)
                ->where("status", 1)
                ->where("is_approved", 1)->get()->take(5);

            $topPicksFromShop = Product::where("shop_profile_id", $shop->id)
                ->where("status", 1)
                ->where("is_approved", 1)
                ->where("product_type", "featured")
                ->get()->take(5);
            /*
            $productsBelongsToSameCategory =  Product::where("category_id", $product->category_id)
                ->where("status", 1)
                ->where("is_approved", 1)->get()->take(30);
            */

            // Similar products and ComiRec load after the page renders (RecommendationController)
            $loadComirec = app(RecommendationSectionService::class)
                ->hasInteractions(Auth::id(), RecommendationSectionService::COMIREC);

            $reviewsQuery = $product->userReviews()->with("user");
            $numberOfReviews = $reviewsQuery->count();
            $userReview = null;
            if (Auth::check()) {
                $userId = Auth::id();
                $userReview = $reviewsQuery->where('user_id', $userId)->first();
                $reviewsQuery = $product->userReviews()
                    ->with('user')
                    ->where('user_id', '!=', $userId);
            }

            $otherReviews = $reviewsQuery->paginate(10);
            $averageRating = round($product->userReviews()->avg('rating'), 1);

            #Check if this product is added into wishlist
            $isInWishlist = false;
            if (Auth::check()) {
                $isInWishlist = auth()->user()->wishlists()
                    ->where('product_id', $product->id)
                    ->exists();
            }

            return view("frontend.pages.product", [
                "categories" => $allCategories,
                "product" => $product,
                "shop" => $shop,
                "productsBelongsToShop" => $productsBelongsToShop,
                "topPicksFromShop" => $topPicksFromShop,
                // "productsBelongsToSameCategory" => $productsBelongsToSameCategory,

                "loadComirec" => $loadComirec,

                "userReview" => $userReview,
                "otherReviews" => $otherReviews,
                "numberOfReviews" => $numberOfReviews,
                "averageRating" => $averageRating,
                "isInWishlist" => $isInWishlist,
                // Stock line with the next delivery, e.g. "Out of stock · back Jan 20, 2027"
                "stockLabel" => app(ProductRestockService::class)->stockLabels(collect([$product]))[$product->id],
            ]);
        } else {
            // Product based on category filter

            $subCategory = null;
            $activeSub = null;
            $brandSlugs = null;
            $brandSlugsID = null;
            $priceRange = null;


            // if Price Order was chosen
            $order = $request->order ?  $request->order : "asc";
            // If Price was chosen
            if ($request->price_range) {
                $priceRange = explode(",", $request->price_range);
            }

            // if brand filter was chosen

            if ($request->brand_slug) {
                $brandSlugs = explode(",", $request->brand_slug);
                foreach ($brandSlugs as $key => $value) {
                    $brandSlugsID[] = Brand::where("slug", $value)->pluck("id")->toArray();
                }
            }
            // If gender was chosen
            $gender = in_array($request->gender, Product::GENDERS) ? $request->gender : null;

            // If type was chosen
            $type = "";
            if ($request->type) $type = $request->type;

            // If subcategory was chosen
            if ($request->subcategory) {
                $subCategory = SubCategory::where("slug", $request->subcategory)->where("status", 1)->first();
                if ($subCategory) {
                    $activeSub = $subCategory->slug;
                }
            };
            $category = Category::where("slug", $request->category)->where("status", 1)->first();

            // Check if category exists
            if (!$category) {
                return redirect()->route('home')->with('error', 'Category not found');
            }

            // fetch brands based on category
            $brands = Brand::with("categories")->whereHas("categories", function ($query) use ($category) {
                $query->where("categories.id", $category->id);
            })->get();

            $products = Product::where([
                ["category_id", $category->id],
            ])
                ->where(function ($query) use ($subCategory) {
                    if ($subCategory) $query->where("sub_category_id", $subCategory->id);
                })
                ->where(function ($query) use ($brandSlugsID) {
                    if ($brandSlugsID) $query->whereIn('brand_id', array_merge(...$brandSlugsID));
                })
                ->where(function ($query) use ($priceRange) {
                    if ($priceRange) {
                        if (isset($priceRange[0]) && isset($priceRange[1]))
                            $query->whereBetween('price', $priceRange);
                        else if (isset($priceRange[0]))
                            $query->where('price', ">=", $priceRange);
                        else
                            $query->where('price', "<=", $priceRange);
                    };
                })
                ->when($type, function ($query) use ($type) {
                    $query->where("product_type", $type);
                })
                ->when(Product::gendersFor($gender), fn ($query, $values) => $query->whereIn("gender", $values))
                ->where("is_approved", 1)
                ->where("status", 1)
                ->orderBy("price", $order)
                ->paginate(12);

            // Offer gender filters only when this category has tagged products
            $genderOptions = Product::where("category_id", $category->id)
                ->where("status", 1)->where("is_approved", 1)
                ->whereNotNull("gender")->distinct()->pluck("gender")->all();
            $genderOptions = array_values(array_intersect(Product::GENDERS, $genderOptions));

            return view("frontend.pages.category", [
                "categories" => $allCategories,
                "category" => $category,
                "products" => $products,
                "activeType" => $type,
                "activeSub" =>  $activeSub,
                "slug" => $category->slug,
                "brands" => $brands,
                "genderOptions" => $genderOptions,
                "activeGender" => $gender,
            ]);
        }
    }


    // Products by search
    // Search products based on keyword, categories, subcategories, brands,

    public function productBySearch(Request $request)
    {
        $allCategories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });
        $keyword = trim((string) $request->keyword);
        $categorySlug = $request->category ? $request->category : "";
        $from = $request->from ? $request->from : 0;
        $to = $request->to ? $request->to : 10000000;
        // Default to relevance when searching, otherwise price low to high
        $order = in_array($request->order, ["asc", "desc"]) ? $request->order : null;
        $priceRange = [$from, $to];
        $brandsSlugsArray =  $request->brand;
        $gender = in_array($request->gender, Product::GENDERS) ? $request->gender : null;

        // Use the search index for keywords when it is configured
        $searchIndex = app(ProductSearchIndex::class);
        // Lower meaning weight than the chatbot: people type product words here
        // Demo searches reuse their saved results
        $matchedIds = ($keyword !== "" && $searchIndex->enabled())
            ? app(DemoAnswerCache::class)->searchIds($keyword, fn () => $searchIndex->ids(
                $keyword, semanticRatio: self::SEARCH_SEMANTIC_RATIO, scoreThreshold: self::SEARCH_SCORE_THRESHOLD))
            : null;

        // Limit a product query to the keyword matches
        $matchKeyword = function ($query) use ($keyword, $matchedIds) {
            if ($matchedIds !== null) {
                $query->whereIn("products.id", $matchedIds ?: [0]);
                return;
            }
            $query->where(function ($q) use ($keyword) {
                $q->where("name", "LIKE", "%$keyword%")
                    ->orWhere("short_description", "LIKE", "%$keyword%")
                    ->orWhere("long_description", "LIKE", "%$keyword%");
            });
        };

        $products = Product::query()
            ->where($matchKeyword)
            ->whereBetween("price", $priceRange)
            ->where("is_approved", 1)
            ->where("status", 1)
            ->where(function ($query) use ($categorySlug) {
                $query->whereHas("category", function ($q) use ($categorySlug) {
                    $q->where("slug", "LIKE", "%$categorySlug%");
                })
                    ->orWhereHas("subCategory", function ($q) use ($categorySlug) {
                        $q->where("slug", "LIKE", "%$categorySlug%");
                    });
            })
            ->when(!empty($brandsSlugsArray), function ($query) use ($brandsSlugsArray) {
                $query->whereHas("brand", function ($q) use ($brandsSlugsArray) {
                    $q->whereIn("slug", $brandsSlugsArray);
                });
            })
            ->when(Product::gendersFor($gender), fn ($query, $values) => $query->whereIn("gender", $values))
            ->with(["category", "brand"])
            ->when(
                $order === null && !empty($matchedIds),
                // Keep the search index relevance order
                fn ($query) => $query->orderByRaw("FIELD(products.id, " . implode(",", array_map("intval", $matchedIds)) . ")"),
                fn ($query) => $query->orderBy("price", $order ?? "asc")
            )
            ->paginate(12);


        // Get categories and brands that have products matching the search keyword
        $relatedCategories = Category::whereHas("products", function ($query) use ($matchKeyword) {
            $query->where($matchKeyword)
                ->where("status", 1)
                ->where("is_approved", 1);
        })->with("subCategories")->get();

        $brands = Brand::whereHas("products", function ($query) use ($matchKeyword) {
            $query->where($matchKeyword)
                ->where("status", 1)
                ->where("is_approved", 1);
        })->get();

        return view("frontend.pages.product-by-search", [
            "categories" => $allCategories,
            "relatedCategories" => $relatedCategories,
            "products" => $products,
            "keyword" => $keyword,
            "brands" => $brands,
        ]);
    }


    // More Products based on type
    public function moreProductsByType(Request $request)
    {

        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });

        $type = $request->type ? $request->type : "featured";
        if ($type == "top") $title = "Top Products";
        else if ($type == "new_arrival") $title = "New Arrival Products";
        else if ($type == "best") $title = "Best Products";
        else if ($type == "featured") $title = "Featured Products";
        else $title = "More Products";
        $filteredProducts = Product::where("product_type", $type)
            ->where("status", 1)
            ->where("is_approved", 1)
            ->with("category", "subCategory", "brand")
            ->orderBy("created_at", "desc")
            ->paginate(40);

        return view("frontend.pages.more-products", [
            "filteredProducts" => $filteredProducts,
            "type" => $type,
            "title" => $title,
            "categories" => $categories,
        ]);
    }


    // More Products based on brand
    public function moreProductsByBrand(Request $request)
    {
        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });

        $brandSlug = $request->brand;
        $brand = Brand::where("slug", $brandSlug)->first();
        if (!$brand) {
            return redirect()->route("not-found");
        }
        $title = "More Products by " . $brand->name;

        $filteredProducts = Product::where("brand_id", $brand->id)
            ->where("status", 1)
            ->where("is_approved", 1)
            ->with("category", "subCategory")
            ->orderBy("created_at", "desc")
            ->paginate(40);

        return view("frontend.pages.more-products", [
            "filteredProducts" => $filteredProducts,
            "type" => "brand",
            "title" => $title,
            "categories" => $categories,
        ]);
    }


    // More Products based on flash sale
    public function moreProductsByFlashSale(Request $request)
    {
        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });

        $title = "More Products by Flash Sale";
        $filteredProducts = Cache::remember('flash_sale_products', 60 * 60, function () {
            return FlashSellItem::with("product")
                ->whereHas("product", function ($query) {
                    $query->where("status", 1)
                        ->where("is_approved", 1);
                })
                ->paginate(40);
        });
        return view("frontend.pages.more-products", [
            "filteredProducts" => $filteredProducts,
            "type" => "flash_sale",
            "title" => $title,
            "categories" => $categories,
            "isFlashSell" => true
        ]);
    }

    // View Shop Page
    public function shop(Request $request)
    {
        $activeSub = null;

        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });
        $title = "Shop";
        $shop = ShopProfile::where("slug", $request->shop)->first();
        if (!$shop) {
            return redirect()->route("not-found");
        }

        // If type was chosen
        $type = "";
        if ($request->type) $type = $request->type;
        // If subcategory was chosen
        $subCategory = null;

        if ($request->subcategory) {
            $subCategory = SubCategory::where("slug", $request->subcategory)->first();
            if (!$subCategory) {
                return redirect()->route("not-found");
            }
            $activeSub = $subCategory->slug;
        }

        // Products from shop
        $shopProducts =  Product::where("shop_profile_id", $shop->id)
            ->where("status", 1)
            ->where("is_approved", 1)
            ->when($type, function ($query) use ($type) {
                $query->where("product_type", $type);
            })
            ->when($subCategory, function ($query) use ($subCategory) {
                $query->where("sub_category_id", $subCategory->id);
            })
            ->with("category", "subCategory", "brand")
            ->orderBy("created_at", "desc")
            ->paginate(20);

        // Get distinct sub categories from shop products
        $shopCategories = Cache::remember("shop_categories_" . $shop->id, 60 * 60, function () use ($shop) {
            return Product::where("shop_profile_id", $shop->id)
                ->where("status", 1)
                ->where("is_approved", 1)
                ->with("category", "subCategory")
                ->get()
                ->pluck('subCategory')
                ->unique('id');
        });
        // Check if the shop is followed by the user, fall if not logged in and not followed
        $isFollowed = !Auth::check() ? false : $shop->shop_followers()->where("user_id", Auth::id())->exists();

        return view("frontend.pages.shop", [
            "categories" => $categories,
            "shopCategories" => $shopCategories,
            "type" => $type,
            "shopSlug" => $shop->slug,
            "shop" => $shop,
            "shopProducts" => $shopProducts,
            "activeType" => $type,
            "title" => $title,
            "activeSub" => $activeSub,
            "isFollowed" => $isFollowed,
        ]);
    }


    // 404 page
    public function notFound()
    {
        $title = "Not Found";
        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });
        return view("frontend.pages.not-found", compact("title", "categories"));
    }

    // Knowledge Base document by URL slug
    public function knowledgeBaseDocument(string $documentSlug)
    {
        $content = KnowledgeBaseDocument::where("slug", $documentSlug)->first();
        if (!$content) {
            return redirect()->route("not-found");
        }

        $title = $content->title;
        $categories = Cache::remember('categories', 60 * 60, function () {
            return Category::where("status", 1)->with('subCategories')->get()->take(20);
        });

        $viewName = "frontend.pages.{$documentSlug}";
        if (!view()->exists($viewName)) {
            return redirect()->route("not-found");
        }

        return view($viewName, compact("title", "categories", "content"));
    }
}
