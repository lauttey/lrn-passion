/* ==========================================================================
   La Rose Noire Passion — ingredient stock for made-to-order items (run once in SSMS on LRNPH_OJT)

   What it does (safe to run more than once; keeps all data):
   1. lrnpassion_ingredients: key ingredients (beans, milk, cups, syrups) with their stock, in g, ml or pcs.
   2. lrnpassion_product_ingredients: recipes, how much one serving of a drink uses (every size or one size).
   3. lrnpassion_ingredient_movements: every restock, use by an order, return, write-off and count correction.
   4. lrnpassion_addons gets ingredient_id and ingredient_quantity, so a choice like Oat milk or Extra shot
      uses up its own ingredient.

   After running it: add your ingredients on Inventory → Ingredients, then give each drink its recipe on
   Manage Menu (edit the drink → Recipe). Drinks without a recipe stay unlimited, as before.
   Rice meals: on Manage Menu set them to "In batches" and log each morning's cook on Inventory.
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
GO

IF OBJECT_ID('dbo.lrnpassion_ingredients', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.lrnpassion_ingredients (
        ingredient_id INT IDENTITY(1,1) NOT NULL,
        ingredient_name NVARCHAR(60) NOT NULL,
        unit NVARCHAR(5) NOT NULL,
        stock_on_hand DECIMAL(12,2) NOT NULL CONSTRAINT DF_lrnpassion_ingredients_stock_on_hand DEFAULT (0),
        low_stock_level DECIMAL(12,2) NULL,
        sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_ingredients_sort_order DEFAULT (0),
        created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_ingredients_created_at DEFAULT (SYSDATETIME()),
        updated_at DATETIME2(0) NULL,
        archived_at DATETIME2(0) NULL,
        deleted_at DATETIME2(0) NULL,
        CONSTRAINT PK_lrnpassion_ingredients PRIMARY KEY (ingredient_id),
        CONSTRAINT CK_lrnpassion_ingredients_unit CHECK (unit IN ('g', 'ml', 'pcs')),
        CONSTRAINT CK_lrnpassion_ingredients_stock CHECK (stock_on_hand >= 0)
    );
    CREATE UNIQUE INDEX UX_lrnpassion_ingredients_ingredient_name ON dbo.lrnpassion_ingredients (ingredient_name) WHERE deleted_at IS NULL;
    PRINT 'Added lrnpassion_ingredients.';
END
GO

IF OBJECT_ID('dbo.lrnpassion_product_ingredients', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.lrnpassion_product_ingredients (
        product_ingredient_id INT IDENTITY(1,1) NOT NULL,
        product_id INT NOT NULL,
        size_id INT NULL,
        ingredient_id INT NOT NULL,
        quantity DECIMAL(10,2) NOT NULL,
        archived_at DATETIME2(0) NULL,
        CONSTRAINT PK_lrnpassion_product_ingredients PRIMARY KEY (product_ingredient_id),
        CONSTRAINT CK_lrnpassion_product_ingredients_qty CHECK (quantity > 0),
        CONSTRAINT FK_lrnpassion_product_ingredients_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id),
        CONSTRAINT FK_lrnpassion_product_ingredients_size_id FOREIGN KEY (size_id) REFERENCES dbo.lrnpassion_product_sizes (size_id),
        CONSTRAINT FK_lrnpassion_product_ingredients_ingredient_id FOREIGN KEY (ingredient_id) REFERENCES dbo.lrnpassion_ingredients (ingredient_id)
    );
    CREATE INDEX IX_lrnpassion_product_ingredients_product_id ON dbo.lrnpassion_product_ingredients (product_id);
    CREATE INDEX IX_lrnpassion_product_ingredients_size_id ON dbo.lrnpassion_product_ingredients (size_id);
    CREATE INDEX IX_lrnpassion_product_ingredients_ingredient_id ON dbo.lrnpassion_product_ingredients (ingredient_id);
    PRINT 'Added lrnpassion_product_ingredients.';
END
GO

IF OBJECT_ID('dbo.lrnpassion_ingredient_movements', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.lrnpassion_ingredient_movements (
        ingredient_movement_id BIGINT IDENTITY(1,1) NOT NULL,
        ingredient_id INT NOT NULL,
        movement_type NVARCHAR(10) NOT NULL,
        quantity_change DECIMAL(12,2) NOT NULL,
        stock_after DECIMAL(12,2) NOT NULL,
        order_item_id INT NULL,
        performed_by INT NULL,
        remarks NVARCHAR(255) NULL,
        moved_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_ingredient_movements_moved_at DEFAULT (SYSDATETIME()),
        CONSTRAINT PK_lrnpassion_ingredient_movements PRIMARY KEY (ingredient_movement_id),
        CONSTRAINT CK_lrnpassion_ingredient_movements_movement_type CHECK (movement_type IN ('RESTOCK', 'USED', 'RETURNED', 'WASTED', 'ADJUSTED')),
        CONSTRAINT CK_lrnpassion_ingredient_movements_qty CHECK (quantity_change <> 0),
        CONSTRAINT FK_lrnpassion_ingredient_movements_ingredient_id FOREIGN KEY (ingredient_id) REFERENCES dbo.lrnpassion_ingredients (ingredient_id),
        CONSTRAINT FK_lrnpassion_ingredient_movements_order_item_id FOREIGN KEY (order_item_id) REFERENCES dbo.lrnpassion_order_items (order_item_id),
        CONSTRAINT FK_lrnpassion_ingredient_movements_performed_by FOREIGN KEY (performed_by) REFERENCES dbo.lrnpassion_users (user_id)
    );
    CREATE INDEX IX_lrnpassion_ingredient_movements_ingredient_id ON dbo.lrnpassion_ingredient_movements (ingredient_id);
    CREATE INDEX IX_lrnpassion_ingredient_movements_order_item_id ON dbo.lrnpassion_ingredient_movements (order_item_id);
    CREATE INDEX IX_lrnpassion_ingredient_movements_performed_by ON dbo.lrnpassion_ingredient_movements (performed_by);
    PRINT 'Added lrnpassion_ingredient_movements.';
END
GO

IF COL_LENGTH('dbo.lrnpassion_addons', 'ingredient_id') IS NULL
BEGIN
    ALTER TABLE dbo.lrnpassion_addons ADD ingredient_id INT NULL, ingredient_quantity DECIMAL(10,2) NULL;
    PRINT 'lrnpassion_addons: added ingredient_id and ingredient_quantity.';
END
GO
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_lrnpassion_addons_ingredient_id')
    ALTER TABLE dbo.lrnpassion_addons ADD CONSTRAINT FK_lrnpassion_addons_ingredient_id FOREIGN KEY (ingredient_id) REFERENCES dbo.lrnpassion_ingredients (ingredient_id);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_lrnpassion_addons_ingredient_id' AND object_id = OBJECT_ID('dbo.lrnpassion_addons'))
    CREATE INDEX IX_lrnpassion_addons_ingredient_id ON dbo.lrnpassion_addons (ingredient_id);
GO
PRINT 'Done: ingredient stock is ready. Add ingredients on Inventory, then recipes on Manage Menu.';
GO
